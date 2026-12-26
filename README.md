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
