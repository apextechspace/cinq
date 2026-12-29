# CINQ Plaza | Portfolio review
Static multipage frontend with a Vercel Node function at /api/enquiry. Local static hosting supports draft downloads. Run with the Vercel development server for the API.

## Email activation
Only enable for an approved deployment after confirming contacts and sender domain. Configure RESEND_API_KEY, CINQ_FROM (verified sender), CINQ_TO (single monitored mailbox), TURNSTILE_SITE_KEY and TURNSTILE_SECRET for the host. Keep secrets server-side. Redeploy and test both recipient inboxes. The function checks the challenge hostname and uses a daily idempotency key to limit retries of identical requests. A successful API response means queued, not delivered. No application database or binding lease. Use the reference in the email subject to manage the thread. Monitor delivery failures in Resend.

## Before public leasing
Confirm brochure information, imagery, map pin, contact channels, fees, privacy notice, rate limits and commercial hosting. The penthouse tour and films are illustrative.
