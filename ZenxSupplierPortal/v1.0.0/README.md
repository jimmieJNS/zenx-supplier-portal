# zenX Supplier Portal v1.0.0

Modern drop-ship / supplier interface for Zen Cart 2.2.x (encapsulated plugin).

Each supplier signs in at `index.php?main_page=zenx_supplier` and sees **only**
products mapped to them (by vendor name and/or manufacturer) and orders that
contain their products — only their own lines.

- Propose stock / cost / retail price changes — nothing changes until the store
  approves in **Admin > Tools > zenX Supplier Portal > Proposals**.
- Add carrier tracking to their orders (written to order history).
- Download product and order-line CSVs.
- Sales reports for their own lines (30/90/365 days).
- Per-supplier permissions, new-order notification emails, login rate limiting,
  audit log, tabbed admin.
- **New supplier accounts are created disabled** and cannot sign in until the
  store enables them.

See INSTRUCTIONS.md. GPL v2.0.
