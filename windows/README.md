# Shop Ledger on a Windows shop computer

One Windows computer runs Shop Ledger for the whole shop. It starts by itself when someone signs in to Windows, and it backs up by itself every hour while the shop works. Phones and tablets on the shop Wi-Fi can open it too. Nothing is on the internet: the data stays on that computer, plus the second copy of the backups.

The app shows in Indonesian unless a user picks English. This guide names each screen in English first, then in Indonesian.

- [What you need](#what-you-need)
- [Making the package](#making-the-package)
- [Trying it out at home first](#trying-it-out-at-home-first)
- [Installing](#installing)
- [Phones and tablets](#phones-and-tablets)
- [Receipts on a 58 mm printer](#receipts-on-a-58-mm-printer)
- [Backups](#backups)
- [Putting a backup back](#putting-a-backup-back)
- [Updating](#updating)
- [Taking it off a computer](#taking-it-off-a-computer)
- [When something is wrong](#when-something-is-wrong)
- [How it works](#how-it-works)

## What you need

- A 64-bit computer with Windows 10 or 11. It stays on and plugged in while the shop is open.
- The package: one zip, about 50 MB ([making the package](#making-the-package)).
- For the second copy of the backups, either:
  - Google Drive for desktop, signed in on that computer (best), or
  - a USB stick that stays plugged in.
- For phones: the phones and the computer on the same Wi-Fi.
- For receipts: a 58 mm USB receipt printer with its Windows driver.

## Making the package

On a developer computer with git, PHP 8.4, Composer and Node.js 22, in the repository:

```powershell
powershell -ExecutionPolicy Bypass -File windows\make-package.ps1
```

The zip lands in `dist\shop-ledger-<date>-<commit>-windows.zip`. It holds:

- the last commit (uncommitted changes are left out);
- its PHP libraries and the built pages;
- PHP 8.4 for Windows, downloaded from php.net and checked against the checksum php.net publishes.

The shop computer needs nothing else: no git, no Composer, no Node.js.

To check a package before it goes to the shop, run it in an empty folder:

```powershell
powershell -ExecutionPolicy Bypass -File windows\test-package.ps1 -Zip dist\<the zip> -Folder C:\Temp\ShopLedgerCheck
```

It installs the package without questions, signs in, puts a backup back, updates it, stops it and takes it off again. Nothing outside that folder changes. The [`windows` check](../.github/workflows/windows.yml) on GitHub runs the same steps on a fresh Windows for every change. There it also signs in through the phone address and checks the firewall rule.

## Trying it out at home first

Everything except the receipt printer can be tried at home, on any Windows computer, with your own router, phone and tablet. Nothing from the test goes to the shop: the shop computer gets a fresh copy from the zip.

1. Install it as in [Installing](#installing). When it asks about keeping the computer awake, answer **n**, so your computer keeps its own sleep settings.
2. Open Shop Ledger on the phone and the tablet with the QR code, and practise the fixed address on your own router.
3. Without a receipt printer, **Print** (Cetak) can still save a receipt as a PDF with **Microsoft Print to PDF**, on A4 paper instead of 58 mm.
4. When you're done, [take it off](#taking-it-off-a-computer) with **Uninstall.cmd**, then delete `C:\ShopLedger`. If you tried the second copy in Google Drive, delete the **Shop Ledger backups** folder there too.

## Installing

1. Copy the zip to the shop computer.
   - Optional: right-click it, choose **Properties**, tick **Unblock**, then **OK**. This saves a Windows warning later.
2. Right-click the zip, choose **Extract All…** and extract it to `C:\`. That gives `C:\ShopLedger`.
   - Don't put it on the desktop or in Documents, OneDrive or Google Drive. A database in a synced folder can break, so the installer refuses those folders.
3. Open `C:\ShopLedger` and double-click **Install.cmd**.
   - If Windows says it protected your PC, choose **More info**, then **Run anyway**.
4. Answer the questions:
   - **Phones on the shop Wi-Fi?** Yes or no. You can change it later.
   - **The owner's login name and full name, then the password twice.** The password needs at least 10 characters, with letters and numbers. Nothing shows while you type it.
   - **The folder for the second copy of the backups.**
     - If Google Drive is signed in, it suggests `G:\My Drive\Shop Ledger backups`: press Enter to take it.
     - For a USB stick, type its letter, such as `E:`.
     - Type `-` for none.
5. With phones on, it asks whether to keep the computer awake while it's plugged in. Answer yes on the shop computer: a computer that sleeps can't answer phones, and the backups wait. Then Windows asks for permission once, for:
   - a firewall rule that lets the shop Wi-Fi reach Shop Ledger;
   - the computer staying awake, if you answered yes.
6. Shop Ledger opens. Sign in as the owner, then:
   - fill in **Shop details** (Data toko): they are printed on every receipt. Further down, set the usual credit term in days (about 120 when farmers pay after the harvest);
   - add the staff accounts and the categories;
   - add the products with their opening stock. A list already kept in Excel comes in at once: save it as CSV, then **Barang → Masukkan dari spreadsheet**. Fill in the expiry date of seed and farm chemicals;
   - in **Pelanggan**, tick **Pedagang** for kiosks that buy to resell: only they get the trader price when they pay cash.

The **Shop Ledger** icon on the desktop opens it in a window of its own. It starts by itself whenever someone signs in to Windows. After a restart, sign in to Windows and it's back within seconds.

To change an answer later, such as phones or the second copy, run **Install.cmd** again. It keeps the data and the accounts, and it backs up before it changes anything.

## Phones and tablets

- Open **Shop details** (Data toko) on the computer. Under **Phones and tablets** (HP dan tablet) is a QR code.
- Connect the phone to the shop Wi-Fi, then scan the code with the phone's camera. Or type the address under it into the phone's browser, such as `http://192.168.1.23:8000`.
- Phones only reach it on the shop's own Wi-Fi: not on mobile data, and not from home. Shop Ledger isn't on the internet.
- The address belongs to the computer on that Wi-Fi, and the router can hand out a different one after it restarts. Then phones stop finding Shop Ledger. To prevent this, give the computer a fixed address in the router's settings:
  1. Open the router's page in a browser. It's usually `http://192.168.0.1` or `http://192.168.1.1` (`ipconfig` shows it as the Default Gateway). The admin password is often on a sticker on the router.
  2. Find **address reservation** or **static DHCP**, usually under LAN or DHCP.
  3. Pick the computer from the list, by its name or its hardware (MAC) address, and keep the address it has now.
  4. If the computer is on Wi-Fi, check that **Random hardware addresses** isn't set to **Change daily** for this network: **Settings > Network & internet > Wi-Fi**, then the network's properties. Otherwise the router sees a new device every day.
- If phones can't reach it:
  - Is the phone on the same Wi-Fi, and not a guest network? Is any VPN on the phone off?
  - Some routers keep Wi-Fi devices apart from each other. Turn that off in the router's settings: it's called **AP isolation** or **client isolation**.
  - Otherwise, run **Install.cmd** again and answer yes to phones. That redoes the firewall step.

## Receipts on a 58 mm printer

1. Install the printer's Windows driver, from the box or the maker's website.
2. In the printer's **Printing preferences**, choose the 58 mm roll paper, often named something like "58mm x 3276mm".
3. In Shop Ledger, open a sale, choose **Receipt** (Struk), then **Print** (Cetak). The first time, set these in the print window:
   - **Printer:** the receipt printer;
   - **Margins:** Default, or None if the receipt is too narrow;
   - **Scale:** 100;
   - **Headers and footers:** off (under **More settings**).

   Edge remembers them, so after that it's two clicks.

On 58 mm paper, the receipt switches to a smaller font, so about 31 characters fit on a line, close to the printer's own font.

## Backups

- Shop Ledger checks every ten minutes while it runs. It backs up when something changed and the newest backup is an hour old. A shop that is closed makes no new backups.
- The backups go to `C:\ShopLedger\storage\app\backups`, and each one is also copied to the second folder.
- It keeps every backup from today and one for each of the last 30 days.
- Each new backup is checked before it counts, so a half-written or damaged file never replaces a good one.
- **Shop details** (Data toko) shows the newest backup, the second folder, and the last check. The owner's dashboard warns:
  - when the backup checks stop, because the part of Shop Ledger that runs them isn't running;
  - when backups fail;
  - when the second folder is out of reach for two hours or more.
- When Google Drive is signed out or the USB stick is out, the copies wait. They catch up when it's back.
- A USB stick can get another letter, say F: instead of E:, after it moves to another port. Google Drive doesn't have this problem.

## Putting a backup back

1. Double-click **Restore.cmd** in `C:\ShopLedger`.
2. It lists the backups newest first, from this computer and from the second folder. Type the number of the one you want.
3. It checks the backup (it refuses a damaged one), then asks you to type **YES**.
4. Shop Ledger restarts with the data from that backup.

Everything entered after that backup is gone from Shop Ledger. The data from just before the restore is kept in `C:\ShopLedger\storage\app\before-restore-<time>`, in case you change your mind.

**If the computer broke:**

1. Install the package on the new computer.
2. Give the same second folder as before, such as the same Google Drive folder.
3. Run **Restore.cmd** and choose the newest backup.

The owner account made during the new setup is then replaced by the accounts in the backup.

## Updating

1. Make a new package and copy it to the shop computer.
2. Extract it somewhere other than `C:\ShopLedger`, such as Downloads.
3. Double-click **Update.cmd** in the new folder. It:
   - stops Shop Ledger;
   - backs up (if the backup fails, nothing is updated);
   - copies the new version into `C:\ShopLedger`, keeping the data, photos, backups and settings;
   - updates the database and starts Shop Ledger again.
4. Delete the extracted folder afterwards.

If an update stops halfway, fix what it reports and run **Update.cmd** again: it carries on.

## Taking it off a computer

1. Double-click **Uninstall.cmd** in `C:\ShopLedger` and type **YES**.
2. It stops Shop Ledger and removes its start at sign-in, its desktop icon and its firewall rule. Windows asks for permission to remove the firewall rule.
3. The data and the backups stay in `C:\ShopLedger`, and the second copy stays where it is. Delete them yourself once you're sure you don't need them.

If the installer kept the computer awake, set sleep back under **Settings > System > Power** (Power & battery on a laptop). To put Shop Ledger back, run **Install.cmd** in the same folder: the data is still there.

## When something is wrong

- **"Can't reach this page" on the computer:** wait ten seconds after signing in to Windows, then reload. If that doesn't help, double-click `windows\Start.cmd`.
- **To stop Shop Ledger:** double-click `windows\Stop.cmd`, for example before moving the folder. It starts again at the next sign-in, or with `windows\Start.cmd`.
- **The logs** are in `C:\ShopLedger\storage\logs`:
  - `windows.log`: starts, stops, restarts and backup checks;
  - `laravel.log`: errors inside the app;
  - `php-errors.log`: errors from PHP itself.
- **"PHP could not start":** the computer is missing the Microsoft Visual C++ Redistributable. The installer offers to install it. You can also get it from <https://aka.ms/vs/17/release/vc_redist.x64.exe>.
- **Another program uses port 8000:** the installer picks the next free port and says so. The desktop icon and the QR code use the right one.

## How it works

| File | What it does |
| --- | --- |
| `make-package.ps1` | Builds the zip: `git archive` of the last commit, `composer install --no-dev`, the front-end build, and PHP from php.net with its checksum checked. |
| `install.ps1` (`Install.cmd`) | Checks the folder and PHP, writes `php.ini` and `.env`, sets up the database, the owner account, the backups and the shortcuts, asks Windows for the firewall rule, and starts Shop Ledger. It can run again at any time. `-Unattended` takes every answer as an option, for tests. |
| `start.ps1` | Keeps Shop Ledger running: PHP's web server with Laravel's router, and `artisan schedule:work` for the backups. If either stops, it starts it again. Only one copy runs per folder. |
| `stop.ps1` | Stops all three. It finds them by their folder in the command line, not by a saved process id, which Windows reuses. |
| `update.ps1`, `restore.ps1`, `uninstall.ps1` | Update, restore and uninstall, as above. |
| `admin-setup.ps1` | The step that needs administrator rights: the firewall rule (private networks, Shop Ledger's PHP and port only), and if you agree, the network marked private and no sleep while plugged in. With `-Remove`, it only takes the firewall rule away. |
| `test-package.ps1` | Installs a package in an empty folder and checks it from start to finish. |

Some choices, and why:

- **A shortcut in the Startup folder,** not Task Scheduler. By default, Task Scheduler stops a task when a laptop switches to battery and after three days, and a sign-in task needs administrator rights to set up.
- **PHP's built-in web server.** It handles one request at a time, which is enough for a counter and a few phones, and there is no web server to install or configure.
- **PHP gets its settings through `PHPRC`.** That way the scheduler and the backup it starts load the same extensions as the web server.
- **The firewall rule is made before PHP first listens.** Otherwise Windows asks about PHP itself, and a click on Cancel there adds a rule that blocks phones. Running Install.cmd again removes such rules.
- **Updates copy with `robocopy /MIR /XJ`.** `public\storage` is a link to the product photos, and the update never follows it or replaces it.
