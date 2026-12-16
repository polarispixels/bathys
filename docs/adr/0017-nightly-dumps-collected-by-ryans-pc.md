# ADR-0017: Nightly Database Dumps, Collected by Ryan's PC

- **Status:** Accepted
- **Date:** December 16, 2026
- **Decided by:** Ryan Grissinger, on Claude's recommendation (using his own drives, not a new cloud account, was his idea)
- **Related:** [backup and restore](../restore.md), [ADR-0016](0016-email-alerts-from-an-outside-uptime-check.md), [#6](https://github.com/polarispixels/bathys/issues/6)

## Context

The catalog holds work that no migration can recreate: books added through Claude, depths, and notes. It was not backed up. Forge's own database backups need its Business plan, and Ryan is on Growth.

## Decision

1. **The server saves a dump every night** with `php artisan bathys:backup`, run by a Forge scheduled job, and keeps the newest 30, plus any that no computer has collected.
2. **Ryan's PC fetches them.** `deploy/collect-backups.sh` runs daily, copies new dumps and book covers over SSH, and then marks them as collected on the server.
3. **Silence is the alarm.** The server pings a Forge heartbeat only when the dump is good and a computer collected one in the last three days. Forge alerts when the ping does not come.

## Alternatives Considered

- **Upgrade Forge to Business.** The least work, for a monthly cost that one small database does not justify.
- **Upload from the server to cloud storage** (S3 or Google Drive). It does not depend on the PC, but it puts a storage credential on a server that hosts other sites, and needs a new account or a Google Cloud project.
- **Only keep dumps on the server.** They would be lost with it.

## Consequences

- The server holds no credential for the place where the copies live. Someone who breaks into it can delete its own dumps, but not the PC's.
- The PC reaches the server with Ryan's existing SSH key, which opens every site on that server and works without a passphrase prompt. The job adds no new access, but it does rely on that key. A separate key that can only read the backups would be safer, and is worth making if another computer ever collects them.
- If the PC is off, the newest dumps exist only on the server. After three days Forge says so.
- One alert covers three failures: a bad dump, a PC that stopped collecting, and a job that never ran. The command's own message says which one it was.
- We maintain about 200 lines that a paid plan would have replaced, and a restore is typed, not clicked.
- A dump holds Ryan's email address and sign-in data, so the copies stay on private drives.
