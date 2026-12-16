# ADR-0016: Email Alerts From an Outside Uptime Check

- **Status:** Accepted
- **Date:** December 16, 2026
- **Decided by:** Ryan Grissinger, on Claude's recommendation (he chose email as the channel)
- **Related:** [ADR-0014](0014-enrichment-through-ports-after-the-response.md), [deployment](../deployment.md), [#6](https://github.com/polarispixels/bathys/issues/6), [#9](https://github.com/polarispixels/bathys/issues/9)

## Context

CI checks the live version after each deploy, but nothing watches the site between deploys. If it goes down, Ryan finds out when he opens it. The application logs errors to a file that nobody reads unless something already looks wrong.

Bathys has one user, no queue worker, and no scheduled jobs. Laravel's `/up` route already answers 200 when the app can start.

## Decision

1. **Alerts go to Ryan by email.**
2. **A free outside service requests `https://bathys.polarispixels.com/up` every five minutes** and emails Ryan when it fails. The service is [UptimeRobot](https://uptimerobot.com/pricing/).
3. **Backup failures send their own email,** from whatever runs the backups (#6).
4. **No error-reporting service yet.** Laravel Nightwatch is reconsidered when the first queued job arrives (#9), because a failed job is silent in a way a broken page is not.

## Alternatives Considered

- **Laravel Nightwatch now.** It reports exceptions and slow requests, and has a free tier. It adds a package and an agent process on a server shared with other sites, which is a lot for one user.
- **A check that runs on the server.** It costs nothing, but it goes down with the server it watches.
- **Forge's health checks.** They run after a deployment, which CI's version check already covers.
- **Slack instead of email.** It needs another connection for no gain with one reader.

## Consequences

- Ryan learns of an outage within about five minutes, without any code in Bathys.
- `/up` proves that Laravel starts. It does not prove that the database answers, so a database failure could go unnoticed. The check can point at the home page instead if that happens.
- An exception on one page still goes only to the log.
- The service is an outside account that can change its terms. On December 16, 2026 its free plan covered 50 addresses, checked every five minutes from North America, with email alerts. Any service that requests a web address can replace it.
