# estreet-ops Auto-deploy test: pushes to main are pulled to the server every 5 minutes.

## Internal tasks (proposed)

The admin **Tasks** page creates task-only accounts and assigns tasks to those
accounts or existing delivery partners. Each task has a title, instructions,
assignee, priority, Japan-time due date, status and result. A task-only account
can sign in on the same partner login page with its registered email. The
session is separate from delivery-partner sessions; no delivery project,
payout, expense, or profile access is granted. Existing partners have a Tasks
tab alongside their usual tabs. Disable task-only accounts to revoke sessions.
Task assignments do not send automatic emails or create payment records.

Task records and hashed, expiring support login/session tokens reside in
`data/v2/internal-tasks.json` in the existing private work-order data directory.
Back up this file alongside the other private work-order data. Never commit
task contents, account emails or live tokens to GitHub. Assign only the minimum
client information needed for a task; no external supplier identity is required.

Run the integration test locally with PHP 8.1+ and mbstring:

```sh
python3 tests/test_tasks.py
```

It starts the actual portal/admin PHP entry points against an isolated
temporary directory and simulated v1 configuration; no production data or
emails are accessed. Before merging, verify in a staging copy with the real
server's PHP version, routing and config; check mobile navigation, existing
partner work orders and pay views, and an admin plus two task-only accounts.
Deployment order copies the new task module before the updated entry points.
Main auto-deploys; do not merge until production rollout is approved.

## eStreet LINE Call support (proposed)

A single public support landing page is deployed at
`https://estreet.jp/hooks/support.php`. The partner portal has a Support tab
and a project-page link; eStreet customer booking emails and private photo
reports link to the same page. Other brands' customer emails are unchanged.
The site only advertises calls during a verified, time-limited on-duty period.
Messages via the existing official LINE account and email remain available.
No personal phone numbers, signed report URLs, addresses, payments, or
operator details are sent to LINE.

Before production rollout:

1. In the eStreet LINE Official Account Manager, enable LINE Call (audio and
   video), enable incoming notifications for the assigned operator and copy
   the **call** URL (not the regular add-friend URL). Test from an authorized
   partner phone and a client device. Verify audio, video, missed/away behavior,
   operator permissions and whether users need to add the official account.
2. In the admin Support tab, paste the tested URL and choose a task-only
   operator or manage availability yourself. The operator receives a
   Support duty control on their existing Tasks page, but cannot edit the
   LINE URL or access delivery records. Availability expires automatically.
   Default is messages-only. A visible "on duty" label is not an assurance
   that the operator is free. Turn duty off when unavailable.
3. Add a link to the existing public website's contact bubble pointing at the
   public support landing page. The public site/contact widget source is not
   part of this repository; do not guess its files or change deployment paths.
4. Verify the links on mobile, confirm customer emails and reports continue
   to hide partner identity, and test outside support hours before going live.

Support settings are kept in the existing private work-order data directory
(`data/v2/support-settings.json`). No credentials or real contact names
belong in the public repository. No LINE API tokens or paid subscription
are needed for the URL-based approach. The LINE Call URL must be copied from
the actual official account and manually tested; do not infer it from a
friend-add link. Status updates do not contact customers or create work orders.
