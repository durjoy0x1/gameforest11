"""Real-browser checkout test (Chromium via Playwright) against tests/e2e/serve.sh.
usage: python3 tests/e2e/browser_checkout.py <site_dir> <base_url> [expect_fixed=1]
Solves the CAPTCHA like a person (clicks the right symbol; the answer is read from the test DB)."""
import hashlib, os, socket, sqlite3, subprocess, sys, time
from playwright.sync_api import sync_playwright

# wa.me stand-in (see wa_stub.py); started here if not already running
if socket.socket().connect_ex(("127.0.0.1", 8443)) != 0:
    subprocess.Popen([sys.executable, os.path.join(os.path.dirname(__file__), "wa_stub.py")], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, stdin=subprocess.DEVNULL, start_new_session=True); time.sleep(2)

site, base = sys.argv[1], sys.argv[2]
db = lambda: sqlite3.connect(site + "/storage/e2e.sqlite")
results = []
def check(cond, name): results.append((bool(cond), name)); print(("PASS " if cond else "FAIL ") + name)

def solve_captcha(page):
    tok = page.locator("input[name=cap_token]").get_attribute("value")
    idx = db().execute("SELECT ans_idx FROM captchas WHERE token_hash=?", (hashlib.sha256(tok.encode()).hexdigest(),)).fetchone()[0]
    page.locator(f".cap-opt input[value='{idx}']").check(force=True)

def fill_checkout(page):
    page.fill("input[name='f[phone]']", "01799999999")
    page.fill("input[name='f[whatsapp]']", "01799999999")
    page.fill("input[name='f[player_uid]']", "123456789")
    page.fill("input[name='f[game_password]']", "secretpw")
    page.locator("input[name='f[account_type]'][value='Google']").check(force=True)

def to_checkout(page):
    page.goto(base + "/game/call-of-duty-mobile")
    page.locator(".pack").first.click()
    page.locator("[data-buy-btn]").click()
    page.wait_for_url("**/checkout")

def orders(): return db().execute("SELECT COUNT(*) FROM orders").fetchone()[0]

with sync_playwright() as p:
    # wa.me -> local stand-in (tests/e2e: python wa_stub on 127.0.0.1:8443) that answers 204, see below
    b = p.chromium.launch(args=["--no-proxy-server", "--host-resolver-rules=MAP wa.me 127.0.0.1:8443, MAP api.whatsapp.com 127.0.0.1:8443"])
    ctx = b.new_context(ignore_https_errors=True)
    # Emulate desktop Chrome + WhatsApp: wa.me hands off to the WhatsApp app ("Open WhatsApp?"), and the
    # tab itself does not navigate. A 204 No Content response has exactly that effect on the tab.

    page = ctx.new_page()
    page.goto(base + "/login"); page.fill("#identifier", "buyer1"); page.fill("#password", "BuyerPass1"); page.click("form button[type=submit]")
    page.wait_for_load_state()

    # 1) normal checkout with CAPTCHA
    to_checkout(page); fill_checkout(page); solve_captcha(page)
    n0 = orders()
    page.locator("form[data-form] button[type=submit]").click()
    time.sleep(4)
    btn = page.locator("form[data-form] button[type=submit]")
    stuck = "/checkout" in page.url and btn.count() > 0 and (btn.is_disabled() or "wait" in (btn.text_content() or "").lower())
    print("  url after submit:", page.url, "| button:", btn.text_content() if btn.count() else None,
          "| errors:", [e.text_content().strip() for e in page.locator(".flash-error, .ff-err").all()] if page.url.startswith("http") else "-")
    check(orders() == n0 + 1, "order created exactly once")
    check(not stuck, "browser is NOT left on checkout with a stuck 'Please wait…' button")
    check("/order/" in page.url, "browser lands on the order page")
    if "/order/" in page.url:
        check(page.locator("text=Order").first.is_visible(), "order page shows the order")
        wa = page.locator("a[href^='https://wa.me/']")
        check(wa.count() > 0, "order page offers the WhatsApp send button (opened by the customer's own tap)")

    # 2) wrong CAPTCHA -> clear error, button usable again, no order
    to_checkout(page); fill_checkout(page)
    tok = page.locator("input[name=cap_token]").get_attribute("value")
    idx = db().execute("SELECT ans_idx FROM captchas WHERE token_hash=?", (hashlib.sha256(tok.encode()).hexdigest(),)).fetchone()[0]
    page.locator(f".cap-opt input[value='{(idx + 1) % 6}']").check(force=True)
    n0 = orders()
    page.locator("form[data-form] button[type=submit]").click(); page.wait_for_load_state(); time.sleep(1)
    btn = page.locator("form[data-form] button[type=submit]")
    check(orders() == n0, "wrong CAPTCHA creates no order")
    check(page.locator(".flash-error").count() > 0, "wrong CAPTCHA shows a clear error")
    check(btn.is_enabled() and "wait" not in btn.text_content().lower(), "button is usable again after an error")

    # 3) retry after the error succeeds
    fill_checkout(page); solve_captcha(page)
    page.locator("form[data-form] button[type=submit]").click(); time.sleep(3)
    check(orders() == n0 + 1 and "/order/" in page.url, "retry after an error creates the order")

    # 4) double click / resubmission of the same form never creates two orders
    to_checkout(page); fill_checkout(page); solve_captcha(page)
    n0 = orders()
    page.evaluate("""() => { const f = document.querySelector('form[data-form]'); const fd = new FormData(f);
        return Promise.all([fetch(location.href, {method:'POST', body: fd, redirect:'manual'}), fetch(location.href, {method:'POST', body: fd, redirect:'manual'})]).then(r => r.map(x => x.status)); }""")
    time.sleep(1)
    check(orders() == n0 + 1, "same checkout form submitted twice at once -> exactly one order")

    # 5) back button after success: button must not stay disabled (bfcache)
    to_checkout(page); fill_checkout(page); solve_captcha(page)
    page.locator("form[data-form] button[type=submit]").click(); time.sleep(2)
    page.go_back(); time.sleep(1)
    btn = page.locator("form[data-form] button[type=submit]")
    check(btn.count() == 0 or btn.is_enabled(), "after Back, the checkout button is not stuck disabled")

    # 6) client-side validation failure (missing required field) never leaves the button in loading state
    to_checkout(page); solve_captcha(page)
    page.locator("form[data-form] button[type=submit]").click(); time.sleep(1)
    btn = page.locator("form[data-form] button[type=submit]")
    check(btn.is_enabled() and "wait" not in btn.text_content().lower(), "browser validation error does not trigger the loading state")
    # 7) CAPTCHA off: two simultaneous submissions of one form -> one order, the second is sent to it
    c = db(); c.execute("UPDATE settings SET v='0' WHERE k='captcha_order'"); c.commit()
    to_checkout(page); fill_checkout(page)
    n0 = orders()
    st = page.evaluate("""() => { const f = document.querySelector('form[data-form]'); const fd = new FormData(f);
        return Promise.all([1,2].map(() => fetch(location.href, {method:'POST', body: fd, redirect:'manual'}).then(r => r.type)));}""")
    time.sleep(1)
    check(orders() == n0 + 1, "token: two simultaneous submissions (no CAPTCHA) -> exactly one order")

    # 8) server/database failure while creating the order -> clear message, button recovers, retry works
    to_checkout(page); fill_checkout(page)
    c = db(); c.execute("ALTER TABLE order_items RENAME TO order_items_x"); c.commit()
    n0 = orders()
    page.locator("form[data-form] button[type=submit]").click(); page.wait_for_load_state(); time.sleep(1)
    btn = page.locator("form[data-form] button[type=submit]")
    check(orders() == n0, "failed order creation leaves no half order")
    check("server problem" in (page.locator(".flash-error").first.text_content() or ""), "server failure shows a clear message")
    check(btn.is_enabled() and "wait" not in btn.text_content().lower(), "button recovers after a server failure")
    c = db(); c.execute("ALTER TABLE order_items_x RENAME TO order_items"); c.commit()
    fill_checkout(page)
    page.locator("form[data-form] button[type=submit]").click(); time.sleep(2)
    check(orders() == n0 + 1 and "/order/" in page.url, "retry after the server recovers creates the order")
    b.close()

bad = [n for ok, n in results if not ok]
print(f"browser checkout: {len(results) - len(bad)} passed, {len(bad)} failed")
sys.exit(1 if bad else 0)
