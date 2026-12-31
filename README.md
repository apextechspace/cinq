# CINQ Plaza leasing desk

Production runs on PHP 8.3 with MySQL or MariaDB on Namecheap. The domain document root is ~/cinq. Keep ~/.env outside every website root with mode 600. Never commit or share it. Use KEY="value" on separate lines. Configure DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS, ADMIN_NOTIFICATION_EMAIL, IMAP_HOST, IMAP_PORT, TURNSTILE_SITE_KEY and TURNSTILE_SECRET. Use cinqplaza.com for mail, SMTP 465, IMAP 993 and hello@cinqplaza.com for the mailbox and notifications. Allow both public hostnames in Turnstile.

## Activate

Back up the database and any existing server rewrite rules. Enable HTTPS, PDO MySQL, mbstring, curl and openssl. IMAP is optional. Use a dedicated database and grant its user schema creation and read/write access.

    cd ~/cinq
    git pull --ff-only origin main
    php portal/console.php setup
    php portal/console.php check
    command -v php

Setup creates cq_ tables and seeds missing floors. Check authenticates SMTP without sending. Configure a cPanel cron job every five minutes using the PHP executable reported above.

    cd /home/insihced/cinq && php portal/console.php worker

Create the first administrator once after cron is configured.

    php portal/console.php user

Store the generated password privately. Visit https://www.cinqplaza.com/admin/ and verify rates before inviting applicants. Create individual staff logins with php portal/console.php user name@example.org staff. Use php portal/console.php reset name@example.org to rotate credentials and invalidate existing sessions.

## Verify and operate

Check /api/enquiry.php returns ready true and test the public form with an address you control. Verify the reference, both inboxes and Outbox. A viewing request requires management confirmation. SMTP acceptance does not guarantee inbox placement. Review ambiguous deliveries in webmail before retrying. New requests, viewing updates, manual messages and retries trigger SMTP dispatch after commit. Keep cron enabled for missed or deferred sends. Outbox shows the last successful CLI worker run (including manual runs) and warns after 12 minutes. The worker attempts up to 15 jobs per run, with four attempts per job. Inbox shows headers and a webmail link. Keep backups private and restrict access to personal data and report downloads.

The production site reads floor prices from the database. Vercel retains the separate Node preview using Resend and static sample configuration. Preview submissions do not populate production. The PHP mailer includes PHPMailer 7.5.3 sources and license under portal/mail. No Composer install required.

Run php tests/portal.php only against a disposable local database ending in _test on 127.0.0.1 after setup. It modifies floors, inserts mock requests and simulates queue processing without sending.
