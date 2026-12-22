# OWASP security review

BookSlot uses the OWASP Top 10 and Application Security Verification Standard as guidance for this review of the application and installer. This document records the controls checked and the remaining deployment verification. It does not represent certification or an independent penetration test.

| Area | BookSlot controls |
| --- | --- |
| Access control | Laravel policies and active workspace membership scope management, record reads and downloads. Guest access expires and is bound to the appointment revision. Forms also bind writes to the displayed appointment so an older tab cannot change a different booking. |
| Authentication and sessions | Laravel handles password hashing, session regeneration, CSRF protection and reset tokens. Authenticated requests check the session against the current password. Browser setup requires a private one-time secret and a short-lived grant bound to the request origin. |
| Injection and input validation | Database queries use bound values. Blade escapes output by default. The installer validates the site origin and database host before writing configuration. The app checks upload type and stores files privately. |
| Cryptographic protections | Production HTTPS uses secure cookies and HSTS. The installer creates a unique application key and enables encrypted session storage. SMTP requires TLS by default. Encrypted fields and backups depend on protecting the configured key. |
| Misconfiguration | The installer checks the document root, requires an empty database and permanently closes after setup. Production-generated links use the configured origin. Responses deny framing, MIME sniffing, object embeds and cross-origin form submission via CSP where the browser supports it. The CSP baseline does not impose a global script policy on Livewire. |
| Abuse and concurrency | Anonymous booking reads and writes, booking recipients, and setup attempts have rate limits. Booking and schedule writes lock the staff schedule, then check availability inside the transaction. |
| Supply chain | Composer and npm dependencies are locked. CI checks Composer advisories, supported database engines and build integrity. Release packages include a SHA-256 checksum. |
| Logging and mail | Database exception reporting omits query contents and bindings. Production does not use log or in-memory mail as a delivery transport. Booking responses suppress referrers and caches. Configure access logs separately to redact private link paths. |

## Verify on each production host

- Run the [post-install checks](INSTALL.md#4-verify-the-install), confirm TLS works through the real proxy, and check that private files are inaccessible. Use a proxy allowlist only when required by your host.
- Check SMTP delivery and cron, and complete a backup restore drill. Verify update and rollback procedures in staging.
- Review server, proxy, CDN and error-reporting settings for sensitive data. Keep `APP_DEBUG=false`. Apply PHP, database and dependency updates as your support policy requires.
- Decide whether deployment policy requires stronger administrator authentication such as MFA, and arrange independent security testing when required by your organization.

## References

- [OWASP Top 10](https://owasp.org/www-project-top-ten/)
- [OWASP Application Security Verification Standard](https://owasp.org/www-project-application-security-verification-standard/)
- [Report a vulnerability](../SECURITY.md)
