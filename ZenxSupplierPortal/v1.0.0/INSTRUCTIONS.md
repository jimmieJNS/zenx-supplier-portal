# zenX Supplier Portal — Instructions

## Install
Copy `ZenxSupplierPortal` into `zc_plugins/` and install/enable it in
Admin > Modules > Plugin Manager. Tables are created automatically.
No supplier can sign in until you create and enable an account.

## Create a supplier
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

## CSV and reports
Suppliers download their products CSV and order-lines CSV from the portal.
Reports show orders/units/line sales for their lines only (cancelled,
refunded and quote-only orders excluded).

## Settings
Portal on/off, approval required, notification emails, what suppliers can
see/propose, session length, failed sign-in limit.

## Uninstall
Disable/remove in Plugin Manager. Supplier, proposal, tracking and audit
tables are kept so history is not lost.
