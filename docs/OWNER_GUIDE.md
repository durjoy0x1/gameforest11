# Owner guide

## Daily routine
1. Dashboard → **Pending review**. Open each order.
2. Check the payment in your *own* bKash/Nagad/Rocket account (a screenshot is not proof). Compare amount, sender number and transaction ID. A warning appears if the same transaction ID was used on another order.
3. Press **💬 WhatsApp customer** (opens WhatsApp with a prefilled message; you press send). Ask anything you need.
4. Change status: *Confirmed* → *Processing* → *Completed*. Use *Rejected / Payment Issue* or *Cancelled* with a reason the customer will see.
5. Need the game password? Order page → **Reveal credentials** (logged). It is deleted automatically when the order is Completed / Cancelled / Rejected.

## Changing things (no coding)
* **Prices / packs:** Games & Products → game → packs table. Old orders keep their original prices.
* **Payment numbers:** Payment Settings. Old orders keep the numbers they were created with.
* **Order form fields:** Forms & Order Flow → builder (labels, placeholders, required, min/max, format, conditional fields, widths, drag order). Edits go to a *draft*; press **Publish** when ready. Version history lets you roll back. Old orders keep what customers submitted.
* **Website look:** Visual Editor — click any text/image/button in the live preview, edit on the right. Add, hide, duplicate, reorder sections (drag), desktop/tablet/mobile preview, undo/redo, Publish, version rollback. Global tab = logo, colours, fonts, shapes.
* **Menu & footer & extra pages:** Pages & Navigation.
* **Staff:** Admin Accounts → add with a role (Order processing only, Content editor, Full admin, Custom). Revoke access instantly.

## Forgot password for admins
**Set it up now, before you need it:** sign in → bottom of the left menu → **Recovery questions**. Pick three questions (national ID number, first phone, birthplace, or your own) and answer them. Answers are stored hashed, like passwords, and capital letters/spaces/dashes are ignored.

If you forget your password: sign-in page → **Forgot password?** → username → answer all three → choose a new password. Every other session is signed out. 5 wrong tries in 24 hours locks recovery for that account for 24 hours.

**Emergency reset (always works, needs access to the server):** XAMPP Control Panel → Shell →
`php C:\xampp\htdocs\gameforest\tools\reset_admin.php` lists admins;
`php C:\xampp\htdocs\gameforest\tools\reset_admin.php USERNAME` prints a temporary password;
`php C:\xampp\htdocs\gameforest\tools\reset_admin.php --create admin` creates an owner when there is none.
The script refuses to run from a browser.

## Forgot password for customers
Customers tap *Forgot password* → WhatsApp opens with a prefilled message to your number. Verify them (e.g. last order ID), then Customers → their profile → **Issue temporary password** and send it on WhatsApp. They are signed out everywhere.

## Things the system deliberately does NOT do
Automatic payment checking, automatic top-up, a cart, or sending WhatsApp messages by itself.

## New storefront design (v2)
The customer site now uses the "Game Forest" look: light mode by default with an optional dark mode switch.
Existing sites are upgraded automatically the first time the design is loaded (your logo, menu, banners and
text blocks are kept). If you want the previous look back, open Visual Editor → History and roll back.

Where to change things:
- **Visual Editor → Sections**: hero banner, service cards, popular games, featured packages, subscription /
  creative-service cards, steps, trust badges, WhatsApp call-out, banners. Every text, image, link and colour.
  Use “Anchor name” on a section so menu links like `/#services` jump to it.
- **Visual Editor → Global**: logo (light + dark), favicon, header buttons, search box, notice bar, pop-up,
  page images, light and dark colours, fonts, footer (about text, links, social media, copyright).
- **Texts & Notices** (admin menu): every sentence customers see — buttons, page titles, order messages,
  login/sign-up texts — plus the notice bar, pop-up and page images. "Save & publish" makes it live.
- **Games & Products**: each game's logo, banner and package images.
