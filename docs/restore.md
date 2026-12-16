# Backup and restore

**Last tested with a production backup:** December 16, 2026. The first production dump was collected on Ryan's PC and restored with the steps in [Test a backup](#test-a-backup). It held 49 books on the shelf and 26 on the wishlist, the same as the live site.

The reasons for this setup are in [ADR-0017](adr/0017-nightly-dumps-collected-by-ryans-pc.md).

## Where the backups are

| What | Where | Kept |
|---|---|---|
| Nightly database dumps | On the server, in `/home/forge/bathys.polarispixels.com/storage/app/backups` | The newest 30, and any not yet collected |
| Copies of the dumps | On Ryan's PC, in the folder named by `BATHYS_BACKUP_DESTINATION` | All |
| Book covers found by enrichment | On Ryan's PC, in `covers/` inside the same folder | All |

Two things are not in a backup, because they can be made again:

- **`APP_KEY` and the other settings** are in Forge's environment editor. If `APP_KEY` is lost, make a new one, sign in with a [sign-in link](deployment.md#authentication), and add your passkeys again.
- **The OAuth keys** are made again by the deploy script. Each MCP client must then connect again.

## How the copies reach the PC

Windows Task Scheduler starts `deploy/collect-backups.sh` in WSL once a day. If the PC was off at that time, the task runs when the PC is next on. The script can also be run by hand at any time.

It reads `~/.config/bathys/backups.env`, which is not in the repository:

```bash
BATHYS_BACKUP_HOST=<the server, as SSH knows it>
BATHYS_BACKUP_DESTINATION=/mnt/<drive>/<folder>
```

Nobody is there to type a passphrase, so SSH must be able to reach the server without asking for anything.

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

**Warning: step 6 empties the live database. Do steps 3 to 5 first. They check the dump you chose and save what is there now.**

1. Connect to the server, and make sure you are in the right site. The server hosts others:

   ```bash
   ssh forge@bathys.polarispixels.com
   cd /home/forge/bathys.polarispixels.com/current && pwd
   ```

2. Close the site to visitors:

   ```bash
   php artisan down
   ```

3. Put the dump you want in your home folder, so that nothing can delete it. If it is on the server, choose it from the list and copy it:

   ```bash
   ls /home/forge/bathys.polarispixels.com/storage/app/backups
   cp /home/forge/bathys.polarispixels.com/storage/app/backups/bathys-YYYY-MM-DD-HHMMSS.dump ~/bathys-restore.dump
   ```

   If it is only on the PC, run this on the PC instead:

   ```bash
   source ~/.config/bathys/backups.env
   scp "$BATHYS_BACKUP_DESTINATION/bathys-YYYY-MM-DD-HHMMSS.dump" "$BATHYS_BACKUP_HOST:bathys-restore.dump"
   ```

4. Check that the dump can be read. If this prints an error, stop and choose another dump:

   ```bash
   pg_restore --list ~/bathys-restore.dump | tail -n 3
   ```

5. Save the database as it is now:

   ```bash
   php artisan bathys:backup
   ```

   Look for a line that starts with `Saved`. An error after that line is about the alert, not the dump. If there is no such line, go on only if the live database is already empty or lost.

6. Empty the database, then restore into it. The second command asks for the database password, which is in Forge's environment editor:

   ```bash
   php artisan db:wipe --force
   pg_restore -h 127.0.0.1 -U bathys -d bathys --no-owner --exit-on-error --single-transaction ~/bathys-restore.dump
   ```

   If the restore fails, the database stays empty and the site stays closed. Fix the cause, and run the second command again.

7. Add any table or column that is newer than the dump:

   ```bash
   php artisan migrate --force
   ```

8. If the covers are lost too, copy them back. Run this on the PC:

   ```bash
   source ~/.config/bathys/backups.env
   rsync -rt "$BATHYS_BACKUP_DESTINATION/covers/" "$BATHYS_BACKUP_HOST:/home/forge/bathys.polarispixels.com/storage/app/public/covers/"
   ```

9. Open the site again, and delete the copy of the dump:

   ```bash
   php artisan up
   rm ~/bathys-restore.dump
   ```

**The restore worked when** the shelf opens, a book you changed before the dump shows that change, and you can sign in.

## Move the backups to another drive

1. Make the new folder. The collector never makes it, so that a missing drive is an error and not a surprise.
2. Copy the old folder's contents into it.
3. Change `BATHYS_BACKUP_DESTINATION` in `~/.config/bathys/backups.env`.
4. Run `deploy/collect-backups.sh`. It prints the name of the newest backup.

## When Forge says a heartbeat was missed

Connect to the server as in step 1 above, and run `php artisan bathys:backup`. Its message names the problem:

- **"No computer has collected the backups":** the dump is fine, but the PC has not fetched one for three days. Turn the PC on, connect the drive, and run `deploy/collect-backups.sh`.
- **"The backup failed":** the reason follows.
- **"The catalog has no books":** the live database is empty. If that is a surprise, restore it.
- **"The heartbeat could not be sent":** the backup is fine, and Forge could not be reached.
- **No problem:** the nightly job did not run. Look at the scheduled job in Forge.
