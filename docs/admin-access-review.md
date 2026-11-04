# Staff access lifecycle and review

This procedure covers staff accounts with access to `/admin`. Assign named accounts only; shared staff logins make audit records and offboarding unreliable.

## Current role scopes

| Role | Current access | Typical assignment |
| --- | --- | --- |
| `content_editor` | Create question drafts and manage content sources | Editorial staff who prepare content but do not approve it |
| `content_reviewer` | Review source rights, verify answers and explanations, publish or retire questions, and review question reports | Independent reviewers |
| `administrator` | All seeded permissions, including billing catalog, AI usage and credit adjustments, audit logs, platform alerts, and content management | A small number of platform operators |

Question access is granted when a user has either the editor or reviewer permission set. Do not grant `administrator` as a shortcut for a content task. The role and permission records are maintained by `ContentPermissionsSeeder`; that seeder adds permissions to existing system roles and does not remove extra manually assigned permissions.

Administrators must enroll an authenticator app at first sign-in and verify a current TOTP code on every sign-in. Recovery codes are displayed once, stored as hashes encrypted at rest, and consumed individually. Administrators can replace the full recovery-code set from **Account security** after verifying a current authenticator code.

Staff-role changes, AI credit adjustments, audit-log exports, and question-content exports require a fresh authenticator code when the last MFA verification is older than 10 minutes. Recovery codes are not accepted for these step-up checks. After verification, the administrator returns to the original form and must submit it again.

## Onboarding

1. Obtain a written approval from the service owner that names the staff member, purpose, role, start date, and any end date. Confirm that the requested role is the least privilege scope that supports the work.
2. Create or identify the staff member's individual account. For a full administrator, use `php artisan exampilot:create-admin staff@example.com` in a protected terminal. The command prompts before granting an existing account access, asks for a matching password of at least 12 characters, verifies the email, and assigns the broad `administrator` role. Sign in at `/admin/login`.
3. For content editor or reviewer access, find the existing account by email under **Admin → Staff access** and assign only the required scoped role. The account must be active and have a verified email. Changes require a reason and are written to the audit log. This screen cannot grant or modify full administrator access.
4. Deliver initial credentials through the approved secret channel. Never put passwords in tickets, chat, shell history, or deployment logs. Confirm the staff member can sign in and can reach only the tools required for the role.
5. First sign-in requires MFA enrollment and saving the one-time recovery codes before continuing to the dashboard.
6. Record the approver, role, account email, provisioning date, and completion evidence in the restricted access register.

The admin provisioning command resets the password and activates the account when it is run for an existing email. Confirm the target account with the operator before proceeding. An account with an admin role is routed to the admin sign-in flow rather than the student workspace.

## Role changes and offboarding

1. Record the request, approval, effective time, and reason in the restricted access register or incident record.
2. For a scoped staff account, use **Admin → Staff access** to remove staff access or suspend the account. The application records the actor, previous/new roles and status, reason, and time; it increments the account's administrator session version so existing admin sessions are rejected on their next request.
3. Full administrator role changes are not available in the staff screen. Use an approved, reviewed maintenance procedure and record the actor/reason; do not use ad hoc production SQL.
4. Revoke provider credentials, API keys, recovery channels, and shared operational secrets the staff member could access. Rotate a shared secret if access cannot be individually revoked.
5. Review recent audit and security events for sensitive activity and assign an owner to any follow-up. Preserve required records under the approved retention policy; do not delete audit history as part of routine offboarding.
6. Record completion time, session-revocation evidence, role removal, and outstanding actions.

The staff screen manages only `content_editor` and `content_reviewer` roles; it deliberately cannot create accounts, alter administrator roles, or reactivate suspended accounts. Full administrator provisioning still uses the protected CLI command. Do not change roles or status directly in production without a reviewed procedure and an audit record.

## Periodic access review

The service owner should review privileged access at least monthly and after every role change, incident, or staff departure.

1. Compare every account with an admin role against the current staff roster and approved access register.
2. Confirm each account is still active, individually owned, and assigned only the role needed. Check the actual role-to-permission assignments, including extra grants that a seeder will not remove.
3. Review administrator last-login activity and recent audit/security events. Investigate unexplained sign-ins, exports, content publication, billing changes, or credit adjustments.
4. Confirm production MFA or the approved equivalent remains active for privileged staff.
5. Remove stale scoped access through the staff screen. For full administrator accounts, use the approved maintenance procedure. Record the approver, reviewer, date, decisions, and follow-up ticket in the restricted register.

The audit log view is available only to `audit.logs.view` holders. Audit exports require a reason and are themselves audited; keep exports in the approved restricted location and delete them according to the retention policy.

## Remaining operational controls

The application enforces TOTP MFA for every administrator and rejects reuse of TOTP or recovery codes. Scoped content-role changes are audited and revoke existing admin sessions independent of the configured session driver. Before launch, test the MFA and recovery flow on staging, confirm production `APP_KEY` backup/retention, and ensure full-administrator provisioning and changes follow the reviewed CLI/maintenance procedure.
