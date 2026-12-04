"""Browser tests: purchase methods per game (admin UI -> customer) and per-method payment verification modes.
usage: python3 tests/e2e/browser_flows.py <site_dir> <base_url>"""
import hashlib, sqlite3, sys, time
from playwright.sync_api import sync_playwright

site, base = sys.argv[1], sys.argv[2]
db = lambda: sqlite3.connect(site + "/storage/e2e.sqlite")
results = []
def check(cond, name): results.append((bool(cond), name)); print(("PASS " if cond else "FAIL ") + name)
def val(sql, *a):
    r = db().execute(sql, a).fetchone(); return r[0] if r else None
def solve(page, purpose_sel="input[name=cap_token]"):
    if page.locator(purpose_sel).count() == 0: return
    tok = page.locator(purpose_sel).get_attribute("value")
    idx = val("SELECT ans_idx FROM captchas WHERE token_hash=?", hashlib.sha256(tok.encode()).hexdigest())
    page.locator(f".cap-opt input[value='{idx}']").check(force=True)

with sync_playwright() as p:
    b = p.chromium.launch()
    adm = b.new_page(viewport={"width": 1400, "height": 1000})
    adm.goto(base + "/luthor/login"); adm.fill("input[name=username]", "owner"); adm.fill("input[name=password]", "OwnerPass12345"); adm.click("button[type=submit]")
    gid = val("SELECT id FROM games WHERE slug='call-of-duty-mobile'")

    # ---- admin creates two purchase methods through the UI -------------------------------------
    for name, desc, badge in [("UID top-up", "Only your Player ID", ""), ("Account login", "We log in to deliver", "LOGIN")]:
        adm.goto(f"{base}/luthor/games/{gid}#purchase-methods")
        row = adm.locator("#purchase-methods tr.new-row")
        row.locator("input[name='pm[new][name]']").fill(name)
        row.locator("input[name='pm[new][description]']").fill(desc)
        row.locator("input[name='pm[new][badge]']").fill(badge)
        adm.locator("#purchase-methods button[type=submit]").click(); adm.wait_for_load_state()
    uid_id = val("SELECT id FROM game_purchase_methods WHERE name='UID top-up'"); acc_id = val("SELECT id FROM game_purchase_methods WHERE name='Account login'")
    check(uid_id and acc_id, "admin created two purchase methods for CODM")
    # assign packs: 80 CP -> UID top-up, 400 CP -> Account login, rest = all methods
    p80 = val("SELECT id FROM packs WHERE game_id=? AND name='80 CP'", gid); p400 = val("SELECT id FROM packs WHERE game_id=? AND name='400 CP'", gid)
    adm.goto(f"{base}/luthor/games/{gid}#packs")
    adm.select_option(f"select[name='packs[{p80}][purchase_method_id]']", str(uid_id))
    adm.select_option(f"select[name='packs[{p400}][purchase_method_id]']", str(acc_id))
    adm.locator("#packs button[type=submit]").last.click(); adm.wait_for_load_state()
    check(val("SELECT purchase_method_id FROM packs WHERE id=?", p80) == uid_id, "admin assigned a pack to a method (Sold via)")

    # ---- customer: choose method first, then packs ----------------------------------------------
    cus = b.new_page(viewport={"width": 1280, "height": 1000})
    cus.goto(base + "/login"); cus.fill("#identifier", "buyer1"); cus.fill("#password", "BuyerPass1"); cus.click("form button[type=submit]"); cus.wait_for_load_state()
    cus.goto(base + "/game/call-of-duty-mobile")
    check(cus.locator(".pm-card").count() == 2, "game page shows the purchase method cards first")
    check(cus.locator(".pack").count() == 0 and cus.locator("text=Choose a purchase method above").count() == 1, "no packs before a method is chosen")
    cus.screenshot(path="/tmp/shots/pm_choose.png", full_page=True)
    cus.locator(".pm-card", has_text="UID top-up").click(); cus.wait_for_load_state()
    names = [t.strip() for t in cus.locator(".pack .pk-main b").all_text_contents()]
    check("80 CP" in names and "400 CP" not in names and "880 CP" in names, "UID top-up shows its packs + all-method packs only (%s)" % names)
    cus.screenshot(path="/tmp/shots/pm_packs.png", full_page=True)
    # tampering: post a pack of the other method with this method -> refused
    tok = cus.locator("form[data-buy] input[name=_csrf]").get_attribute("value")
    r = cus.request.post(base + "/game/call-of-duty-mobile/buy", form={"_csrf": tok, "pm": str(uid_id), f"sel[{p400}]": "1"}, max_redirects=0)
    check(r.status == 302 and "/checkout" not in (r.headers.get("location") or ""), "pack from another method refused by the server")
    cus.locator(f"#pack-{p80}").click()
    cus.locator("[data-buy-btn]").click(); cus.wait_for_url("**/checkout")
    check(cus.locator(".summary", has_text="UID top-up").count() == 1, "checkout shows the chosen purchase method")
    for f, v in [("phone", "01799999999"), ("whatsapp", "01799999999"), ("player_uid", "123456789"), ("game_password", "secretpw")]:
        cus.fill(f"input[name='f[{f}]']", v)
    cus.locator("input[name='f[account_type]'][value='Google']").check(force=True)
    solve(cus)
    cus.locator("form[data-form] button[type=submit]").click(); time.sleep(2)
    pid = val("SELECT public_id FROM orders ORDER BY id DESC LIMIT 1")
    check(val("SELECT purchase_method FROM orders WHERE public_id=?", pid) == "UID top-up", "order stores the purchase method")

    # ---- payment page: per-method verification mode -----------------------------------------------
    c = db()
    c.execute("UPDATE payment_methods SET verify_mode='sms', auto_verify=1, sms_provider='BKASH', account_number='01711111111' WHERE name='bKash'")
    c.execute("UPDATE payment_methods SET verify_mode='manual', auto_verify=0, sms_provider='', account_number='01822222222' WHERE name='Nagad'")
    c.execute("UPDATE settings SET v='1' WHERE k='sms_verify_enabled'")
    if not c.execute("SELECT 1 FROM settings WHERE k='sms_verify_enabled'").fetchone(): c.execute("INSERT INTO settings (k,v) VALUES ('sms_verify_enabled','1')")
    c.commit()
    cus.goto(base + "/order/" + pid)
    pay = cus.locator("a[href$='/pay']")
    check(pay.count() > 0, "order page offers website payment (an SMS method is active)")
    cus.goto(base + "/order/" + pid + "/pay")
    check(cus.locator("[data-mode-fields=sms]").is_hidden() and cus.locator("[data-mode-fields=manual]").is_hidden(), "mixed modes: fields appear only after choosing a method")
    cus.locator(".method", has_text="bKash").click()
    check(cus.locator("#sms_trx_id").is_visible() and cus.locator("#sender_number").is_hidden() and cus.locator("#screenshot").is_hidden(), "bKash (SMS): only the Transaction ID is asked")
    cus.screenshot(path="/tmp/shots/pay_sms.png", full_page=True)
    cus.locator(".method", has_text="Nagad").click()
    check(cus.locator("#sms_trx_id").is_hidden() and cus.locator("#sender_number").is_visible() and cus.locator("#screenshot").is_visible(), "Nagad (manual): sender number, Trx ID and screenshot asked")
    cus.screenshot(path="/tmp/shots/pay_manual.png", full_page=True)
    # submit manual payment for Nagad (no screenshot requirement in this test: make it optional)
    c = db(); c.execute("UPDATE config_docs SET published=replace(published, '\"shot\":1', '\"shot\":0') WHERE doc_key='payment_page'"); c.commit()
    cus.goto(base + "/order/" + pid + "/pay"); cus.locator(".method", has_text="Nagad").click()
    cus.fill("#sender_number", "01799999999"); cus.fill("#trx_id", "NAGADMAN1")
    solve(cus)
    cus.locator("form[data-pay] button[type=submit]").click(); time.sleep(2)
    check(val("SELECT status FROM orders WHERE public_id=?", pid) == "review", "manual method -> order goes to manual review (no SMS needed)")
    check(val("SELECT COUNT(*) FROM payment_verifications WHERE order_id=(SELECT id FROM orders WHERE public_id=?)", pid) == 0, "manual payment does not create an SMS verification request")
    b.close()

bad = [n for ok, n in results if not ok]
print(f"browser flows: {len(results) - len(bad)} passed, {len(bad)} failed")
sys.exit(1 if bad else 0)
