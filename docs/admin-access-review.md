# Staff access lifecycle and review

This procedure covers staff accounts with access to `/admin`. Assign named accounts only; shared staff logins make audit records and offboarding unreliable.

## Current role scopes

| Role | Current access | Typical assignment |
| --- | --- | --- |
| `content_editor` | Create question drafts and manage content sources | Editorial staff who prepare content but do not approve it |
| `content_reviewer` | Review source rights, verify answers and explanations, publish or retire questions, and review question reports | Independent reviewers |
| `administrator` | All seeded permissions, including billing catalog, AI usage and credit adjustments, audit logs, platform alerts, and content management | A small number of platform operators |

Question access is granted when a user has either the editor or reviewer permission set. Do not grant `administrator` as a shortcut for a content task. The role and permission records are maintained by `ContentPermissionsSeeder`; that seeder adds permissions to existing system roles and does not remove extra manually assigned permissions.

## Onboarding

1. Obtain a written approval from the service owner that names the staff member, purpose, role, start date, and any end date. Confirm that the requested role is the least privilege scope that supports the work.
2. Create or identify the staff member's individual account. For a full administrator, use `php artisan exampilot:create-admin staff@example.com` in a protected terminal. The command prompts before granting an existing account access, asks for a matching password of at least 12 characters, verifies the email, and assigns the broad `administrator` role. Sign in at `/admin/login`.
3. Do not use the full administrator command for content editor or reviewer access. This repository has no staff account screen or supported scoped-role CLI command yet. Provision or change those roles only through a reviewed, tracked maintenance procedure that updates the role assignment and records the approval; do not use ad hoc production SQL.
4. Deliver initial credentials through the approved secret channel. Never put passwords in tickets, chat, shell history, or deployment logs. Confirm the staff member can sign in and can reach only the tools required for the role.
5. Before production access, satisfy the production runbook's MFA or equivalent protected sign-in gate. This application does not currently implement privileged MFA itself.
6. Record the approver, role, account email, provisioning date, and completion evidence in the restricted access register.

The admin provisioning command resets the password and activates the account when it is run for an existing email. Confirm the target account with the operator before proceeding. An account with an admin role is routed to the admin sign-in flow rather than the student workspace.

## Role changes and offboarding

1. Record the request, approval, effective time, and reason in the restricted access register or incident record.
2. For an immediate departure or suspected compromise, disable the account first by setting its `users.status` to a non-`active` value, then remove the staff role assignment. `EnsureActiveAccount` rejects non-active accounts and logs out that session on its next protected request.
3. Revoke active sessions using the procedure for the configured session driver. The local example uses file sessions; production may use a database or another store. Verify that the staff member can no longer use an existing session. Do not delete session rows unless the deployed driver and user ID scope have been confirmed.
4. Revoke provider credentials, API keys, recovery channels, and shared operational secrets the staff member could access. Rotate a shared secret if access cannot be individually revoked.
5. Review recent audit and security events for sensitive activity and assign an owner to any follow-up. Preserve required records under the approved retention policy; do not delete audit history as part of routine offboarding.
6. Record completion time, session-revocation evidence, role removal, and outstanding actions.

There is no automated staff offboarding command or administrator user-management page yet. Role and status changes made directly in the database are not automatically written to `audit_logs`; until a supported workflow exists, capture the change in the restricted access register and use a reviewed maintenance procedure.

## Periodic access review

The service owner should review privileged access at least monthly and after every role change, incident, or staff departure.

1. Compare every account with an admin role against the current staff roster and approved access register.
2. Confirm each account is still active, individually owned, and assigned only the role needed. Check the actual role-to-permission assignments, including extra grants that a seeder will not remove.
3. Review administrator last-login activity and recent audit/security events. Investigate unexplained sign-ins, exports, content publication, billing changes, or credit adjustments.
4. Confirm production MFA or the approved equivalent remains active for privileged staff.
5. Remove stale access and record the approver, reviewer, date, decisions, and follow-up ticket in the restricted register.

The audit log view is available only to `audit.logs.view` holders. Audit exports require a reason and are themselves audited; keep exports in the approved restricted location and delete them according to the retention policy.

## Open operational gap

Scoped role provisioning, role-change audit events, immediate session revocation across every supported session driver, and privileged MFA need supported application workflows before routine production staff administration is considered complete. Track those controls as launch work; this document does not claim that a written procedure implements them.
