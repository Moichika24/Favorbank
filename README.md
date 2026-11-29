# FavorBank (HTML + CSS + JS)

## Run in VS Code
1. File > Open Folder > `favorbank`
2. Install the **Live Server** extension, right-click `index.html` > *Open with Live Server*
   (double-clicking `index.html` also works).

Demo logins: maya@demo.com / ben@demo.com (password `demo123`), admin@favorbank.ph (`admin123`).
To test escrow: book as Maya, sign out, sign in as the provider and confirm on both sides.
Reset demo data: run `API.call('resetDemo')` in the browser console, then refresh.

## Files
- `index.html` structure · `css/style.css` design · `js/app.js` interactions · `js/api.js` data layer
- `database/favorbank.sql` MySQL tables to import in phpMyAdmin

## Connect phpMyAdmin later
1. Import `database/favorbank.sql`. 2. In `js/api.js` set `USE_BACKEND: true`.
3. Create `php/<action>.php` for each action in `Local` (register, login, logout, session, profile, addSkill,
listings, createListing, book, transactions, confirm, dispute, disputes, resolve, ledger).
Each reads JSON, uses PDO and returns `{status:"OK", data:...}` or `{status:"FAILED", error_code, message}`.
No UI code needs to change.
