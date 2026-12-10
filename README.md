# Shop Ledger

Sales, stock, credit and cash records for a small shop: a counter screen with receipts, debts both ways, returns, stock cards and the reports an owner checks at the end of the day.

It is a rebuild of a shop system I first wrote in 2018 for a farm-supply shop. The 2018 version worked, but it had security holes and bugs a shop owner would notice. This version starts again on Laravel 13, keeps the same purpose, and has a test for every problem the old one had ([the full list is below](#what-i-fixed-from-my-2018-version)).

<p>
  <img src="docs/screenshots/counter.png" alt="The counter screen with two products in the cart and the change worked out" width="68%">
  &nbsp;
  <img src="docs/screenshots/phone-counter-id.png" alt="The same counter screen on a phone, in Indonesian, in the dark theme" width="26%">
</p>

## What it does

- **Counter screen.** Search by name or scan a code, as fast as a barcode scanner types. The server picks the price list from the customer and the payment type, so the browser never sends a price: retail for walk-in buyers and farmers paying cash, trader for customers marked as traders paying cash, credit for anyone who pays later. It works out the change and prints a 58 mm receipt.
- **Credit both ways.** Customers who pay later and suppliers the shop pays later, with due dates, part payments and late badges. The owner sets the usual credit term (30 days to start; about 120 for pay-after-harvest). The dashboard lists what falls due within 10 days. A debt can be written off by the owner, with a reason that stays on record. If the customer pays after all, the payment takes back that much of the write-off.
- **Returns, and no editing.** Sales returns and purchase returns are capped by what was actually sold or bought. Nothing is edited or deleted: a wrong sale or purchase is voided, its stock goes back, and it stays visible as voided.
- **Stock.** Moving-average cost (calculated with bcmath), a stock card per product that matches the stock figure, and stock counts that book what was found or lost.
- **Expiry dates.** Seed and farm chemicals get the expiry date printed on each delivery. A report estimates what is on the shelf by date (oldest sold first), and the dashboard warns 60 days ahead (the owner can change that).
- **Spreadsheets.** The product list comes in from Excel or Google Sheets (CSV, Indonesian or English column names, "Rp 10.000" prices), with a preview that names each problem row and saves nothing until all rows are right. The list goes out the same way, to change many prices at once and bring them back.
- **Cash book.** Only real cash: credit sales, write-offs and amounts taken off a debt stay out of it. Income and expenses typed in by hand always show. A cashier sees today only, to check the drawer at closing time.
- **Reports.** Profit and loss, customer debts, supplier debts, sales by day and best sellers, stock value. Reports that cover a period open on the current month and show the dates they cover.
- **Staff.** Owner, admin and cashier roles. The owner sets two limits for cashiers: the biggest discount on one line (10% to start), and how many days back a sale, payment or return may be dated (1 to start, so yesterday's paper notes can still be typed in). Login with a username, two-factor codes and passkeys. A session lasts a shop day (12 hours); a phone that was left open longer goes to the sign-in page with a short note instead of an error. No public sign-up, and an account can be switched off.
- **Indonesian and English,** chosen per user. A test fails if any text on screen has no Indonesian translation.
- **Backups.** While the shop works, it backs up every hour when something changed, checks each backup before it counts, and copies it to Google Drive or a USB stick. The owner's dashboard says so when backups stop.
- **A Windows kit.** One zip with PHP included puts it on a Windows shop computer in a few minutes. It starts with Windows, phones on the shop Wi-Fi open it with a QR code, and updating it, putting a backup back or taking it off again is a double-click ([the guide](windows/README.md)).

| | |
|---|---|
| ![Dashboard](docs/screenshots/dashboard.png) | ![Profit and loss](docs/screenshots/profit-and-loss.png) |
| **Dashboard:** today's sales and the debts falling due | **Profit and loss:** returns, write-offs and stock counts included |
| ![Customer debts](docs/screenshots/customer-debts.png) | ![Stock card](docs/screenshots/stock-card.png) |
| **Customer debts:** grouped per customer, late ones marked | **Stock card:** every movement, linked to its sale or purchase |
| ![Sales report](docs/screenshots/sales-report.png) | <img src="docs/screenshots/receipt.png" alt="A 58 mm receipt" width="55%"> |
| **Sales report:** best sellers and day by day | **Receipt:** sized for a 58 mm printer |

## How it is built

- **Laravel 13** on PHP 8.4, **Livewire 4** single-file pages, **Flux** (free edition) for the interface, **Fortify** for login, **SQLite** for the data.
- **Every change goes through an action class** in `app/Actions/`. It checks permission first, then validates, then does all its writes in one database transaction that locks the rows it changes (products always in id order).
- **Two devices at once.** SQLite saves one change at a time, so the app runs it in WAL mode with `IMMEDIATE` transactions. When the counter PC and a phone sell the last bag at the same moment, one sale goes through and the other cashier is told it's sold out. With SQLite's default mode, the second cashier got a "database is locked" error instead. [`ConcurrentSalesTest`](tests/Feature/ConcurrentSalesTest.php) checks this with two real PHP processes sharing one database file.
- **Money is whole rupiah** in integer columns. Only the average cost has decimals, and it is calculated with bcmath, not floats.
- **Reports are plain classes** in `app/Reports/`, tested on their own.
- **Checks:** Pest tests, Larastan at level 7 and Pint, run by GitHub Actions on Ubuntu on every push. A second workflow builds the Windows package, then installs it on a fresh Windows, signs in, puts a backup back, updates it and stops it.

## What I fixed from my 2018 version

I reviewed the 2018 code in December 2026 and listed 8 security problems (A) and 12 bugs (B). Each one now has a test, and the test carries a `2018 bug` comment with its number.

| # | 2018 problem | Now | Test |
|---|---|---|---|
| A1 | Detail and print pages put the id from the URL straight into SQL. The report date filters did the same. | Ids are route-bound models. Dates that aren't real dates are ignored. | [`InjectionTest`](tests/Feature/Pages/InjectionTest.php) |
| A2 | The dashboard, the detail and print pages, and all income and expense pages needed no login. | Every page needs a login and the right role. | [`AccessTest`](tests/Feature/Pages/AccessTest.php) |
| A3 | A GET link with no login wiped a customer's debt and saved no reason. | Write-off is an owner-only action with a reason, kept on record. | [`SalesTest`](tests/Feature/Shop/SalesTest.php) |
| A4 | `role != 1 && aktif != 1` let every active user into user management. The owner's own reports checked for the wrong role. | One permission list per role: owner, admin, cashier. | [`AbilitiesTest`](tests/Feature/Shop/AbilitiesTest.php), [`UsersTest`](tests/Feature/Shop/UsersTest.php) |
| A5 | A product photo kept its uploaded name inside `public/`, so an uploaded `x.php` could run. | Only real images get through, stored under a random name with an image extension. | [`ProductsTest`](tests/Feature/Shop/ProductsTest.php) |
| A6 | Income and expense notes and product names were printed without escaping. | All output is escaped. | [`InjectionTest`](tests/Feature/Pages/InjectionTest.php) |
| A7 | Prices came from read-only inputs that the browser could change. | The server picks the price list and the price. | [`SalesTest`](tests/Feature/Shop/SalesTest.php) |
| A8 | Anyone could sign up at `/register`. Login ignored switched-off accounts. Some actions were GET links with no CSRF check. | No sign-up. A switched-off account can't log in and is logged out on its next click. Actions are POST requests with CSRF protection. | [`AuthenticationTest`](tests/Feature/Auth/AuthenticationTest.php) |
| B9 | Customer payments were never linked to their sale, so debts never went down. | A payment belongs to its sale. The debt goes down and the sale is marked paid. | [`SalesTest`](tests/Feature/Shop/SalesTest.php) |
| B10 | The debt reminders were always empty (`!= null` in SQL). | The dashboard lists debts due within 10 days. | [`ReportsTest`](tests/Feature/Shop/ReportsTest.php) |
| B11 | Editing a sale, purchase or return could never work. | No editing at all. A wrong record is voided and stays on record. | [`SalesTest`](tests/Feature/Shop/SalesTest.php), [`PurchasesTest`](tests/Feature/Shop/PurchasesTest.php) |
| B12 | Deleting a sale or purchase never put the stock back. | Voiding puts the stock back. | [`SalesTest`](tests/Feature/Shop/SalesTest.php), [`PurchasesTest`](tests/Feature/Shop/PurchasesTest.php) |
| B13 | A sale could take more than the stock. Negative stock broke the average cost. Zero amounts and oversized discounts got through. Nothing ran in a transaction. | The server checks stock and amounts inside one locked transaction. | [`SalesTest`](tests/Feature/Shop/SalesTest.php), [`InventoryTest`](tests/Feature/Shop/InventoryTest.php) |
| B14 | A return that cleared the whole debt didn't mark the sale as paid. | It does, for sales and for purchases. | [`SaleReturnsTest`](tests/Feature/Shop/SaleReturnsTest.php), [`PurchasesTest`](tests/Feature/Shop/PurchasesTest.php) |
| B15 | A sales return was capped by today's stock. A purchase return could send the same goods back again and again. | Returns are capped by what was sold or bought, minus earlier returns. | [`SaleReturnsTest`](tests/Feature/Shop/SaleReturnsTest.php), [`PurchasesTest`](tests/Feature/Shop/PurchasesTest.php) |
| B16 | The cash book dropped hand-typed entries and counted write-offs and credit returns as cash. | Only real cash, and typed entries always show. | [`ReportsTest`](tests/Feature/Shop/ReportsTest.php) |
| B17 | Profit and loss ignored returns and other income. | Both are in. | [`ReportsTest`](tests/Feature/Shop/ReportsTest.php) |
| B18 | Every report opened on Nov 2017 – Feb 2018. | Reports open on the current month, and the date fields show the period in use. | [`ReportsTest`](tests/Feature/Shop/ReportsTest.php), [`PeriodPageTest`](tests/Feature/Pages/PeriodPageTest.php) |
| B19 | User management crashed on Linux: `use App\user;` but the file is `User.php`. | The whole test suite runs on Ubuntu on every push. | [`tests.yml`](.github/workflows/tests.yml) |
| B20 | Login probably failed on a fresh install: Laravel expected `email`, the form sent `username`. | Staff log in with a username, not case sensitive. | [`AuthenticationTest`](tests/Feature/Auth/AuthenticationTest.php) |

## Try it

### On your computer

You need PHP 8.4 (with the `pdo_sqlite` and `bcmath` extensions), Composer 2 and Node 22.

```bash
composer setup                                  # install, create .env and the database, build the front end
php artisan migrate:fresh --seeder=DemoSeeder   # a demo shop with 60 days of history
composer dev                                    # then open the address it prints
```

The demo shop, "Toko Tani Contoh", has sales, purchases, debts, returns and a stock count spread over the 60 days up to today. Log in as `pemilik` (owner), `admin` or `kasir` (cashier), password `password`.

### The demo image

The [`Dockerfile`](Dockerfile) builds the public demo: the app with `DEMO_MODE=true` and the demo shop seeded when the image is built.

- **One click to sign in** as the owner, an admin or a cashier, and a banner on every page.
- **Every visitor shares the same logins**, so the demo refuses changes to passwords, two-factor, passkeys, profiles, staff accounts, the shop details and product photos, on the screens and on the server. The language switch is kept in each visitor's own session. ([`config/demo.php`](config/demo.php), [`DemoModeTest`](tests/Feature/DemoModeTest.php))
- **Always today.** Each container start moves the demo data forward so its newest sale is today, keeping every due date the same distance from its sale. ([`demo:refresh`](app/Console/Commands/RefreshDemo.php), [`DemoRefreshTest`](tests/Feature/DemoRefreshTest.php))
- **Wiped every 30 minutes.** The image saves the seeded data when it is built ([`demo:snapshot`](app/Console/Commands/SnapshotDemo.php)). The first visit 30 minutes after the last reset puts it back and moves it to today, so nothing a visitor types stays for long. ([`DemoData`](app/Support/DemoData.php), [`DemoResetTest`](tests/Feature/DemoResetTest.php))
- **Harmless if switched on by mistake.** Demo mode only takes effect on a database made by the demo seeder, so `DEMO_MODE=true` in a real shop changes nothing. ([`Demo`](app/Support/Demo.php), [`DemoModeTest`](tests/Feature/DemoModeTest.php))
- **Checked on every push:** GitHub Actions builds the image, starts it and signs in as a visitor would ([`demo.yml`](.github/workflows/demo.yml)). [`render.yaml`](render.yaml) runs it on Render's free plan.

```bash
docker build -t shop-ledger-demo .
docker run --rm -p 8080:10000 shop-ledger-demo   # then open http://localhost:8080
```

## Tests

```bash
composer test   # Pint, Larastan (level 7), then the Pest tests
```

## Using it in a real shop

**On a Windows computer,** the usual shop computer, use the kit in [`windows/`](windows/README.md). It builds one zip with PHP included. `Install.cmd` sets it up in a few minutes: the owner account, backups with a second copy, starting with Windows, and phones on the shop Wi-Fi. The guide also covers the 58 mm receipt printer, updates, putting a backup back, and what to do when something is wrong.

**Anywhere else,** such as a Linux machine:

1. Install it as above, but skip the demo data. The seeder refuses to run on a database that already has users.
2. In `.env`, set `APP_ENV=production` and `APP_DEBUG=false`. With debug on, an error page shows code, file paths and request details to anyone on the shop's network. For Indonesian by default, also set `APP_LOCALE=id`. Each person can still switch language under Settings → Profile.
3. Run `php artisan optimize`. It caches the settings, routes and pages, so run it again after every update and every change to `.env`.
4. Create the first owner. The command asks for the password twice:

   ```bash
   php artisan shop:owner budi "Budi Santoso"
   ```

5. Fill in **Shop details** (printed on every receipt), then add staff accounts, categories and products with their opening stock, one by one or from a spreadsheet (**Products → Import from a spreadsheet**).
6. **Backups.** Keep Laravel's scheduler running: `php artisan schedule:work`, or cron calling `php artisan schedule:run` every minute. Every ten minutes it checks, and it backs up when the data changed and the newest backup is an hour old. The backups go to `storage/app/backups/`: every one from today and one a day for 30 days. Each new backup passes SQLite's integrity check before it counts. Set `BACKUP_COPY_TO` to a folder on another disk to get a second copy of each: a backup on the same disk is lost with the disk. With `APP_ENV=production`, the owner's dashboard warns when backups stop or the copies can't reach their folder.
7. **Putting a backup back.** Check the backup first: `php artisan shop:check-backup storage/app/backups/<file>`. Stop the app and the scheduler. Move `database/database.sqlite` to a safe folder, together with `database.sqlite-wal` and `database.sqlite-shm` if they are there: they belong to it, and left behind they would be applied to the restored copy. Copy the backup to `database/database.sqlite`, run `php artisan migrate --force`, then start the app again.

## Credits

Built on the Laravel Livewire starter kit. The shop icon is Heroicons' building-storefront (MIT), as shipped with Flux.
