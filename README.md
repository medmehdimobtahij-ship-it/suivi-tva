# Suivi TVA

[![Tests](https://github.com/medmehdimobtahij-ship-it/suivi-tva/actions/workflows/tests.yml/badge.svg)](https://github.com/medmehdimobtahij-ship-it/suivi-tva/actions/workflows/tests.yml)

**[▶ Try the live demo](https://suivi-tva-demo.pages.dev)** · runs entirely in your browser (PHP compiled to WebAssembly), with fictitious data: nothing is sent or saved.

Every month, an accounting firm has to know which clients must file which VAT return, by which date, and who on the team is on it.
In practice that lives in a spreadsheet nobody keeps up to date, and you find out a return was late when the penalty letter arrives.

I built this so that every morning the screen answers three questions: what has to be filed this month, what is already filed, and who is handling the rest.

![The month's VAT returns](docs/suivi.png)

## What it does

The tax logic comes first. For each client, it works out what is due in the month you are looking at:

- **CA3 (réel normal)**: monthly, or quarterly when the client's last filings cover three months.
- **Réel simplifié**: the 3514 instalments in July and December, and the annual CA12 (in May, or in the month the past filings show when the year-end isn't December).
- **Franchise or not subject to VAT**: nothing. A regime can still be forced by hand when the data is wrong or the client changed regime.

The deadline is the client's usual filing day, taken from its past filings (the most frequent day, ignoring one-off extensions), then moved to the next working day for weekends and French public holidays.
A client with no history uses the day you typed in, or the 24th.

"Filed" is read from the data, never ticked by hand, so the screen can't say a return is done when it isn't.
The one exception is a client you added yourself with no filing history: there you mark it filed, and the app records who did it.

On top of that, the team tracks each client month by month: status (to do, to review, waiting for documents, ready, filed but not yet visible in the data), who is on it, priority, and one note per person.
Each edit only saves its own field, so two people can work on the same client at the same time without overwriting each other.
If someone changed the general note while you were typing, your save is refused and you get their version back. Every change goes into the client's history.

![Client file](docs/fiche.png)

**It works with or without ComptaZap.** If the firm uses ComptaZap (a Windows app that collects filings from the tax portal), the browser reads its local SQLite files with sql.js and only sends what's needed, nothing to install.
Without it, you import a CSV of clients with their regime and filing day (or paste the cells from Excel), past filings too if you have them, or add clients one by one. Example files are in `exemples/`.

Optional extras: Microsoft sign-in with MFA, a button that opens the PDF of a return from the firm's SharePoint, and an "Open in Pennylane" link per client.

I wrote it in plain PHP 8 and JavaScript, without a framework, so it runs on basic shared hosting.

An import that would suddenly drop more than half the clients or filings is refused until you confirm it, so a half-read database can't wipe the month.

## Try it

You need PHP 8.2+ with `mbstring`. No account, no internet.

- Windows: `demo.bat`
- macOS / Linux: `./demo.sh`

Then open http://127.0.0.1:8105 and sign in with `demo` / `demo`.
The demo has about twenty made-up clients, two fake colleagues (Alice and Karim), and dates built around today, so there is always something late and something due this week.
Anything that would call an outside service is switched off.

## Use it for real

1. Copy `config.exemple.json` to `config.json` and list your team in `comptes` (`id:Name,id:Name`).
2. Run `php outils/initialiser.php`. It creates the accounts and prints a temporary password for each one, to change in Paramètres.
3. Point the web server's root to `public/` (the `.htaccess` files are there for Apache). The data stays in `data/`, outside the web root.
4. Import your clients, from ComptaZap or from a CSV (`exemples/dossiers.csv` shows the columns).
5. Microsoft sign-in, SharePoint PDFs and Pennylane links stay off until you fill in their keys in `config.json`.

## Tests

`pip install pytest requests cryptography` then `python -m pytest tests -q` (set `PHP` to your php executable if it's not on the PATH).

They start the real PHP server on a temporary folder, with fake Microsoft, SharePoint and Pennylane servers.
They cover the deadline rules (holidays, quarterly detection, instalments, CA12), both ways of building the portfolio, two people editing at once, and the demo making no outside call.

## Limits

- Data is stored in JSON files behind a lock. Fine for a small team, not for fifty people.
- Only the common returns are handled (CA3, 3514, CA12). Things like the 3519 refund claim aren't.
- The ComptaZap import depends on its database layout. If a new version changes it, the import needs an update.
- Microsoft, SharePoint and Pennylane are only tested against fake servers here.

The interface is in French, since it was made for a French firm.

MIT licence. Made by Mehdi Mobtahij.
