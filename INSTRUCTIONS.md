# zenX Supplier Portal — Instructions

## Install
Copy `ZenxSupplierPortal` into `zc_plugins/` and install/enable it in
Admin > Modules > Plugin Manager. Tables are created automatically.
Suppliers can sign up themselves and pick their vendor/manufacturer for immediate access (verify each pick in admin).

## Supplier sign-up (split screen)
The portal page is split screen: **sign in** on the left, **sign up** on the
right. A supplier enters company, name, email, their own username and
password, phone (optional), and **picks their vendor or manufacturer from a
dropdown** (with product counts). That pick is mapped immediately, so they
sign in and see those products/orders right away — nobody has to wait for
you to be at the computer. Picking **Not listed / not sure** leaves them
unmapped (no products) until you map them.

**Risk — read this:** anyone can pick another vendor and see that vendor's
products, costs and order lines until you act. So every self-pick:
- emails you right away ("SELF-PICKED ... verify!"),
- writes an audit-log warning (`signup_self_mapped`),
- lands in Admin > Tools > zenX Supplier Portal > Suppliers >
  **Self-picked sign-ups to verify**, where you click **Verified — keep
  access**, **Disable**, or **Edit / remap**.

Check that queue (and your email) whenever a supplier signs up. If you don't
want self-service access, turn off **Sign-up dropdown** in Settings — then
sign-ups see nothing until you map them under **New sign-ups needing
mapping** (Map & grant access / Disable). Settings can also turn sign-up or
the email off entirely. Sign-in accepts username or email.

## Preview as vendor (see what they see)
Admin > Tools > zenX Supplier Portal > Suppliers:
- **Preview as vendor** card: pick any vendor or manufacturer, click
  Preview as vendor — their exact portal opens in a new tab (dashboard,
  products, orders, costs, reports), even before they have an account.
- Or use the **👁 Preview as vendor** button on a supplier account to
  see that account's own mapping and permissions (works even if the
  account is disabled).

Preview is **read-only for 30 minutes**: proposals, tracking, price-sheet
uploads, CSV/sheet downloads and password changes are blocked, a banner
shows whose view it is, and **Exit preview** ends it. No supplier
password is needed or shown. Each preview is written to the audit log
(`admin_preview_started`). Previewing a bare vendor/manufacturer shows
all permissions on.

## Create a supplier yourself
Admin > Tools > zenX Supplier Portal > Suppliers:
1. Company, contact, sign-in email, starting password (10+ characters).
2. Map them: **vendor name** (must match the product vendor value exactly —
   pick from the dropdown list) and/or a **manufacturer**. A product is
   theirs when either matches. No mapping = they see nothing.
3. Tick permissions, then tick **Enabled** when ready. Give them the portal
   address and password yourself; they can change the password in the portal.

Portal address: `https://yourstore.example/index.php?main_page=zenx_supplier`

## Proposals
Suppliers propose stock quantity, cost or retail price changes from
My Products. Proposals wait on the Proposals tab. **Approve & apply** writes
the new value to the product; **Reject** changes nothing. You can add a note
the supplier sees. Approval can be turned off in Settings (auto-apply) —
leave it on unless you fully trust the supplier.

## Orders and tracking
Suppliers see orders containing their products, only their lines, and
city/state/ZIP (customer name/address only if you turn it on in Settings).
They add carrier + tracking number; it is saved on the Tracking tab and
written to the order history. Order status is not changed automatically.
Enabled suppliers can be emailed when a new order contains their products.

## Price lists on file
Admin > Tools > zenX Supplier Portal > **Price Sheets** is the store's
price-list archive. Use **Add price lists to the archive** to upload one or
more historical or current lists, assign them to a supplier account (or an
archive folder/brand when there is no account yet), and search/download them
later. Tick **Current price list** only for the list(s) that supplier should
see in their portal. Historical lists left unticked are **admin-only**: the
supplier cannot see or download them. You can change **Supplier can see**,
**Current**, review status, or the assigned supplier on any row.

Suppliers see a **Current price list on file** section on their Price Sheets
tab and can download only their own visible/current lists. They can also
upload a new sheet for store review; uploading never imports or reprices
anything. Accepted types are checked by extension, MIME type and file
signature: PDF, Excel (xlsx/xls/xlsm), CSV/TSV, ODS, TXT/Markdown/JSON,
JPG/PNG, ZIP, DOCX and EML for the admin archive. Files are stored under
random non-executable names in `images/zenx_supplier_price_sheets/`
(deny-all .htaccess/web.config), and downloads only work from admin or that
supplier's portal. Turn supplier uploads off globally in Settings, or per
supplier with the "Upload price sheets" permission.

## CSV and reports
Suppliers download their products CSV and order-lines CSV from the portal.
Reports show orders/units/line sales for their lines only (cancelled,
refunded and quote-only orders excluded).

## Settings
Portal on/off, approval required, notification emails, what suppliers can
see/propose, session length, failed sign-in limit, supplier sign-up and
the self-pick dropdown (immediate access) on/off.

## Uninstall
Disable/remove in Plugin Manager. Supplier, proposal, tracking, price-sheet
and audit tables (and uploaded files) are kept so history is not lost.


## v1.5.2 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
