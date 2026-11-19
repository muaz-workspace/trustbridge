# TrustBridge demo server on a Windows PC (WSL)

This moves the public demo (`https://trustbridge.motoride.site`) from the Mac to a Windows 11 PC that stays on.
Windows stays as it is; the server runs inside **WSL** (Ubuntu inside Windows). The address, the Stripe
webhook, the APK and the share links do not change, because the same Cloudflare Tunnel moves with it.

```
Phone / emulator ──HTTPS──> Cloudflare ──tunnel──> PC: Windows 11
                                                    └─ WSL Ubuntu 24.04
                                                        ├─ trustbridge-tunnel     (cloudflared)
                                                        ├─ trustbridge-web        (php artisan serve :8000)
                                                        ├─ trustbridge-scheduler  (deadlines, reminders)
                                                        └─ MySQL 8 (database "trustbridge")
```

It is the same setup as `demo-start.sh` on the Mac, but the three parts are **systemd services**, so they start
by themselves whenever WSL starts, and WSL is started when you log in to Windows.

| File | Where it runs | What it does |
| --- | --- | --- |
| `backend/server/export-from-mac.sh` | Mac | Packs what is not in Git: database data, `.env.demo`, uploaded files, Firebase key, tunnel credentials |
| `backend/server/setup-wsl.sh` | WSL, once | Installs PHP 8.4, MySQL, Composer, cloudflared; loads the data; creates the three services |
| `backend/server/windows-keep-wsl-running.ps1` | Windows, once | Starts WSL at login and keeps it running; no sleep while plugged in |
| `backend/server/update.sh` | WSL, after each push | `git pull`, packages, migrations, restart |

## Important: only ONE demo server at a time

Both computers can run the tunnel `trustbridge`. If both run it, Cloudflare sends each request to either one,
and they have **different databases**, so deals would appear and disappear. After the move, never run
`demo-start.sh` on the Mac again (local development with `composer serve` is fine: it does not use the tunnel).

## What you need

- The PC: Windows 11, 16 GB RAM, about 10 GB free disk, internet (cable is better than Wi-Fi).
- A USB stick (to carry the bundle, which contains secrets).
- The GitHub account that can see the private repo `muaz-workspace/trustbridge`.

## Step 1 (Mac): make the bundle

1. Stop the demo: press **Ctrl+C** in the `demo-start.sh` terminal. Also stop `composer serve` if it runs.
2. Run:
   ```bash
   cd ~/Documents/TrustBridge/backend
   ./server/export-from-mac.sh
   ```
   It creates `~/Desktop/trustbridge-server-bundle.tar.gz` (a few MB).
3. Copy that file to the USB stick. **Do not** send it by WhatsApp, e-mail or Git: it holds `APP_KEY`, the Stripe
   and Brevo keys and the tunnel credentials.

From now until Step 5 the demo is offline.

## Step 2 (PC, Windows): install WSL

1. Right-click Start > **Terminal (Admin)**, then:
   ```powershell
   wsl --install -d Ubuntu-24.04
   ```
2. Restart the PC if asked. Ubuntu opens and asks for a **username and password** (Linux only; remember the
   password, `sudo` asks for it).
3. Check it is WSL 2 and the name: `wsl -l -v` should show `Ubuntu-24.04` with VERSION `2`.

Ubuntu 24.04 on WSL has systemd turned on already. If `setup-wsl.sh` says it is not, follow the message it prints.

## Step 3 (PC, inside Ubuntu): get the code

Open **Ubuntu** from the Start menu (this is the Linux shell; everything below runs there).

```bash
sudo apt update && sudo apt install -y git gh
gh auth login            # GitHub.com > HTTPS > Login with a web browser; follow the code
gh repo clone muaz-workspace/trustbridge ~/trustbridge
```

Keep the code inside Linux (`~/trustbridge`), not under `/mnt/c/...`: it is much faster there.

## Step 4 (PC, inside Ubuntu): run the setup

1. Copy the bundle from the USB stick to your Windows **Downloads** folder.
2. In Ubuntu (replace `YourWindowsName` with your Windows user folder name):
   ```bash
   cd ~/trustbridge
   ./backend/server/setup-wsl.sh /mnt/c/Users/YourWindowsName/Downloads/trustbridge-server-bundle.tar.gz
   ```
   It asks for your Ubuntu password once (sudo) and takes about 5-10 minutes. At the end it prints:
   ```
   Users: 8, deals: 9
   Local  http://127.0.0.1:8000/up                -> 200 (want 200)
   Public https://trustbridge.motoride.site/up   -> 200 (want 200; ...)
   ```
   (Your numbers can differ: they are the users and deals that came from the Mac.)
3. Delete the bundle from Downloads, from the USB stick and from the Mac Desktop.

What the script did, in short: installed PHP 8.4 (the packages need 8.4 or newer, Ubuntu only has 8.3, so it uses
the `ondrej/php` package source), MySQL 8, Composer and cloudflared; created the database and a `trustbridge`
MySQL user with a random password (written into `.env.demo` on the PC); built the tables with the same Laravel
migrations as on the Mac and then loaded only the data (so the Mac's newer MySQL does not matter); copied the
uploaded files and the Firebase key; moved the tunnel credentials to `~/.cloudflared`; created and started the
three services.

## Step 5 (PC, Windows): keep it running

WSL stops by itself when no Windows program uses it, so the services would stop too. Fix that once:

1. In Ubuntu, copy the script to Windows:
   ```bash
   cp ~/trustbridge/backend/server/windows-keep-wsl-running.ps1 /mnt/c/Users/YourWindowsName/Downloads/
   ```
2. In **Terminal (Admin)** (Windows):
   ```powershell
   cd $HOME\Downloads
   powershell -ExecutionPolicy Bypass -File .\windows-keep-wsl-running.ps1
   ```
   It adds the scheduled task **TrustBridge server** (starts WSL hidden when you log in) and turns off sleep and
   hibernate while plugged in.
3. **Log in automatically after a restart** (otherwise after a Windows Update restart the server waits for someone
   to type the password):
   - Settings > Accounts > Sign-in options: turn **off** "For improved security, only allow Windows Hello sign-in".
   - Press Win+R, type `netplwiz`, untick "Users must enter a user name and password", OK, enter your password.
4. **Windows Update:** Settings > Windows Update > Advanced options > **Active hours**: set them to cover the times
   you demo (e.g. 8:00-23:00), so restarts happen at night. After a restart the PC logs in and the server returns.
5. **Power cut (optional):** in the PC's BIOS/UEFI, set "Restore on AC power loss" / "After power failure" to
   **Power On**, so the PC starts again by itself.

Test it: restart Windows, do nothing, wait 2 minutes, then open `https://trustbridge.motoride.site/up` on your phone.

## Daily use

All in Ubuntu on the PC (`APP_ENV=demo` is set for you, so `php artisan ...` uses `.env.demo`):

| Task | Command |
| --- | --- |
| Are the services running? | `systemctl status trustbridge-web trustbridge-scheduler trustbridge-tunnel` |
| Live server log | `journalctl -u trustbridge-web -f` (Ctrl+C to leave) |
| Laravel errors | `tail -50 ~/trustbridge/backend/storage/logs/laravel.log` |
| New code from GitHub (after you push on the Mac) | `~/trustbridge/backend/server/update.sh` |
| Restart everything | `sudo systemctl restart trustbridge-web trustbridge-scheduler trustbridge-tunnel` |
| Stop the demo for a while | `sudo systemctl stop trustbridge-tunnel` (start again: `start`) |
| Database (command line) | `sudo mysql trustbridge` |
| Create a staff account | `php artisan admin:create email@example.com "Name" --role=reviewer` |

Changed `.env.demo` on the PC? Restart `trustbridge-web` and `trustbridge-scheduler` (same as on the Mac:
`artisan serve` reads the settings only when it starts).

## Going back to the Mac

The PC now has the newest data. To make the Mac the demo server again: on the PC run
`sudo systemctl disable --now trustbridge-tunnel trustbridge-web trustbridge-scheduler`; then on the Mac run
`demo-start.sh` again. The Mac's database does **not** have what happened on the PC in between.

## Problems

| What you see | What to do |
| --- | --- |
| `https://trustbridge.motoride.site` gives **530** / 1033 | Tunnel not connected: `systemctl status trustbridge-tunnel`, `journalctl -u trustbridge-tunnel -n 50` |
| **502** | Tunnel is fine but Laravel is not: `systemctl status trustbridge-web`, then `laravel.log` |
| Everything stops after a few minutes | WSL was shut down: check the task "TrustBridge server" in Task Scheduler, or run the `.ps1` again |
| Login works but IC numbers / bank numbers look broken | The PC has a different `APP_KEY`. It must be the Mac's `.env.demo` exactly |
| No push notifications | `storage/app/firebase-service-account.json` missing on the PC (the inbox still works) |
| Deals appear and disappear | The Mac is running the tunnel too. Stop `demo-start.sh` on the Mac |

## Security notes (for the viva)

- Only **dummy IC data** and Stripe **test mode**: the PC is a demo machine, not production.
- The PC has no open ports: the tunnel only makes outgoing connections, so no router port-forwarding is needed and
  the PC's IP address is not exposed.
- MySQL listens only inside WSL, with its own user and a random password.
- Automatic Windows login means anyone sitting at the PC can open it: keep it somewhere private.
- `.env.demo`, the Firebase key and the tunnel credentials stay out of Git on the PC too (`chmod 600`).
