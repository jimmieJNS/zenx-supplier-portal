# zenX Supplier Portal v1.5.1

Modern drop-ship / supplier interface for Zen Cart 2.0.0–2.2.3 (encapsulated plugin).

Each supplier signs in at `index.php?main_page=zenx_supplier` and sees **only**
products mapped to them (by vendor name and/or manufacturer) and orders that
contain their products — only their own lines.

- Propose stock / cost / retail price changes — nothing changes until the store
  approves in **Admin > Tools > zenX Supplier Portal > Proposals**.
- Add carrier tracking to their orders (written to order history).
- Download product and order-line CSVs.
- Sales reports for their own lines (30/90/365 days).
- Admin price-list archive: keep every historical list on file, search/assign/download;
  suppliers see only their Current/supplier-visible list(s), history stays admin-only.
- Upload price sheets (PDF, Excel, CSV/TSV, ODS, TXT, JPG/PNG) for store review;
  admin downloads/reviews them on the Price Sheets tab. Nothing imports automatically.
- Per-supplier permissions, new-order notification emails, login rate limiting,
  audit log, tabbed admin.
- **Split-screen sign in / sign up:** suppliers create their own username and
  password, **pick their vendor/manufacturer from a dropdown**, and see those
  products/orders **immediately**. Because anyone could pick another vendor,
  every pick is emailed to the store, audit-logged as a warning, and queued in
  Admin > Suppliers > **Self-picked sign-ups to verify** (verify / disable /
  remap). "Not listed" picks and dropdown-off mode wait for store mapping.

- **Admin Preview as vendor:** Admin > Suppliers > pick a vendor/manufacturer
  (or the button on a supplier account) to see their exact portal,
  read-only for 30 minutes. No supplier password needed; changes and
  downloads are blocked in preview; every preview is audit-logged.

See INSTRUCTIONS.md. GPL v2.0.

## Changelog

- v1.5.1 2026-12-24: fixed Price Sheets search bouncing to admin home
  (GET form was missing the hidden `cmd` field; browsers discard the
  action query string on GET submit). Matching count, filtered
  pagination, named no-match message, search param renamed
  q->search (sanitizer was stripping & so A&M became AM), literal
  LIKE wildcards,
  version pill corrected.
- v1.5.0 2026-12-23: admin price-list archive with Current/supplier-visible flags.
- v1.4.0 2026-12-23: Admin Preview as vendor (picker + per-account,
  one-time 30-minute read-only code, banner/Exit preview, audit log);
  Zen Cart 2.0.0–2.2.3 compatibility folded in.

- v1.3.0 2026-12-22: sign-up vendor/manufacturer dropdown, immediate mapped
  access, self-pick audit warning + admin verify queue + email;
  allow_signup_self_map setting.

- v1.2.0 2026-12-22: supplier self-signup (split screen, own username/
  password, immediate sign-in, zero visibility until admin maps vendor/
  manufacturer; login by username or email; honeypot + signup rate limit;
  admin mapping queue + badge; allow_signup setting).

- v1.0.1 2026-12-22: admin page header/CSS fix - the page now loads
  admin_html_head.php inside a proper doctype/head/body structure (v1.0.0
  omitted it, so the admin header rendered unstyled), with explicit
  light/dark colours for cards, tabs, tables and inputs. No logic,
  schema or data change.
- v1.1.0 2026-12-22: supplier price-sheet uploads with safe file types
  (extension + MIME + magic-byte checks, size limit setting, random
  non-executable stored names in a deny-all folder, download only through
  admin or that supplier's portal, review status + note, email alert) and
  a tab-click fix (generic .tabs class renamed, explicit tab JS).


## v1.5.2 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
