# Backup and restore

**Last tested with a production backup:** not yet ([#6](https://github.com/polarispixels/bathys/issues/6)). On December 16, 2026 a dump of the local database was restored with the commands below, and every table count matched.

The reasons for this setup are in [ADR-0017](adr/0017-nightly-dumps-collected-by-ryans-pc.md).

## Where the backups are

| What | Where | Kept |
|---|---|---|
| Nightly database dumps | On the server, in `/home/forge/bathys.polarispixels.com/storage/app/backups` | The newest 30 |
| Copies of the dumps | On Ryan's PC, in the folder named by `BATHYS_BACKUP_DESTINATION` | All |
| Book covers found by enrichment | On Ryan's PC, in `covers/` inside the same folder | All |

Two things are not in a backup, because they can be made again:

- **`APP_KEY` and the other settings** are in Forge's environment editor. If `APP_KEY` is lost, make a new one, sign in with a [sign-in link](deployment.md#authentication), and add your passkeys again.
- **The OAuth keys** are made again by the deploy script. Each MCP client must then connect again.

## Test a backup

This test uses the database container on your own computer. It does not touch production. Do it after any change to the backup, and once every three months.

1. Start the local database:

   ```bash
   docker compose up -d --wait
   ```

2. Find the newest dump:

   ```bash
   source ~/.config/bathys/backups.env
   DUMP="$(ls "$BATHYS_BACKUP_DESTINATION"/bathys-*.dump | tail -n 1)"; echo "$DUMP"
   ```

3. Restore it into a new, empty database:

   ```bash
   docker compose exec -T postgres createdb -U bathys bathys_restore_test
   docker compose exec -T postgres pg_restore -U bathys --no-owner --exit-on-error --single-transaction -d bathys_restore_test < "$DUMP"
   ```

4. Count the books on the shelf and on the wishlist:

   ```bash
   docker compose exec -T postgres psql -U bathys -d bathys_restore_test -c "select status, count(*) from books group by status"
   ```

5. Compare the counts with the live site. If they differ, and no book was added since the dump, stop and find out why.
6. Delete the test database:

   ```bash
   docker compose exec -T postgres dropdb -U bathys bathys_restore_test
   ```

7. Write the date at the top of this page.

## Restore production

**Warning: step 5 replaces everything in the live database. Do not skip step 3, which saves what is there now.**

1. Connect to the server, and make sure you are in the right site. The server hosts others:

   ```bash
   ssh forge@bathys.polarispixels.com
   cd /home/forge/bathys.polarispixels.com/current && pwd
   ```

2. Close the site to visitors:

   ```bash
   php artisan down
   ```

3. Save the database as it is now. If the output does not say `Saved`, stop:

   ```bash
   php artisan bathys:backup
   ```

4. Choose the dump to restore, and put its name in `DUMP`. If the dump is only on the PC, first copy it to this folder with `scp`:

   ```bash
   ls ../storage/app/backups
   DUMP=../storage/app/backups/bathys-YYYY-MM-DD-HHMMSS.dump
   ```

5. Restore it. The command asks for the database password, which is in Forge's environment editor. If the command fails, it changes nothing:

   ```bash
   pg_restore -h 127.0.0.1 -U bathys --no-owner --clean --if-exists --exit-on-error --single-transaction -d bathys "$DUMP"
   ```

6. Add any table or column that is newer than the dump:

   ```bash
   php artisan migrate --force
   ```

7. If the covers are lost too, copy them back. Run this on the PC:

   ```bash
   source ~/.config/bathys/backups.env
   rsync -rt "$BATHYS_BACKUP_DESTINATION/covers/" "$BATHYS_BACKUP_HOST:/home/forge/bathys.polarispixels.com/storage/app/public/covers/"
   ```

8. Open the site again:

   ```bash
   php artisan up
   ```

**The restore worked when** the shelf opens, a book you changed recently shows that change, and you can sign in.

## Move the backups to another drive

1. Make the new folder. The collector never makes it, so that a missing drive is an error and not a surprise.
2. Copy the old folder's contents into it.
3. Change `BATHYS_BACKUP_DESTINATION` in `~/.config/bathys/backups.env`.
4. Run `deploy/collect-backups.sh`. It prints the name of the newest backup.

## When Forge says a heartbeat was missed

Connect to the server as in step 1 above, and run `php artisan bathys:backup`. Its message names the problem:

- **"No computer has collected the backups":** the dump is fine, but the PC has not fetched one for three days. Turn the PC on, connect the drive, and run `deploy/collect-backups.sh`.
- **"The backup failed":** the reason from Postgres follows.
- **"The heartbeat could not be sent":** the backup is fine, and Forge could not be reached.
- **No problem:** the nightly job did not run. Look at the scheduled job in Forge.
