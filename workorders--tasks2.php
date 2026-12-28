<?php
/** Internal task assignments. No work-order, Stripe, payroll or delivery-partner records are modified. */
declare(strict_types=1);

const T2_STATUS = ['upcoming' => 'Upcoming · 今後', 'todo' => 'To do · 未着手', 'doing' => 'In progress · 作業中', 'blocked' => 'Blocked · 保留', 'done' => 'Completed · 完了', 'cancelled' => 'Cancelled · 取消'];
const T2_PRIORITY = ['normal' => 'Normal · 通常', 'high' => 'High · 高', 'urgent' => 'Urgent · 緊急'];
const T2_COOKIE = 'w2task';

/* Separate, outside-public-root storage. Serialize all writes and replace atomically.
   An invalid existing file is an error, never an empty database to overwrite. */
function t2_read(): array {
    $path = w2_data('internal-tasks.json');
    if (!is_file($path)) return ['accounts' => [], 'tasks' => [], 'tokens' => []];
    $raw = file_get_contents($path);
    if ($raw === false) throw new RuntimeException('Cannot read tasks');
    $d = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    foreach (['accounts', 'tasks', 'tokens'] as $key) if (!is_array($d[$key] ?? null)) throw new RuntimeException('Invalid task store');
    return $d;
}
function t2_mutate(callable $fn) {
    $path = w2_data('internal-tasks.json');
    $h = fopen($path . '.lock', 'c');
    if (!$h || !flock($h, LOCK_EX)) throw new RuntimeException('Cannot lock tasks');
    @chmod($path . '.lock', 0600);
    $tmp = null;
    try {
        $d = t2_read();
        $r = $fn($d);
        $tmp = tempnam(dirname($path), '.tasks-');
        if ($tmp === false) throw new RuntimeException('Cannot save tasks');
        $bytes = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($tmp, $bytes) !== strlen($bytes) || !chmod($tmp, 0600) || !rename($tmp, $path)) throw new RuntimeException('Cannot save tasks');
        $tmp = null;
        return $r;
    } finally {
        if (is_string($tmp) && is_file($tmp)) unlink($tmp);
        flock($h, LOCK_UN); fclose($h);
    }
}
function t2_text($v, int $max): string {
    return is_string($v) ? trim(mb_substr($v, 0, $max)) : '';
}
function t2_email($v): string { return strtolower(t2_text($v, 254)); }
function t2_valid_date(string $date): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) return false;
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    return checkdate($m, $d, $y);
}
function t2_account_active(array $d, string $em): bool {
    return !empty($d['accounts'][$em]['active']) && p2_by_login($em) === null;
}
function t2_coordinator_active(array $d, string $em): bool {
    return t2_account_active($d, $em) && ($d['accounts'][$em]['role'] ?? 'task') === 'coordinator';
}
function t2_people(array $d): array {
    $o = [];
    foreach (p2_all() as $em => $p) $o[$em] = ($p['name'] ?? $em) . ' (delivery partner)';
    foreach ($d['accounts'] as $em => $p) if (t2_account_active($d, $em)) $o[$em] = ($p['name'] ?? $em) . (($p['role'] ?? 'task') === 'coordinator' ? ' (coordinator)' : ' (task only)');
    asort($o, SORT_NATURAL | SORT_FLAG_CASE);
    return $o;
}
function t2_access(array $d, string $em, bool $support): bool {
    return $support ? t2_account_active($d, $em) : p2_get($em) !== null;
}
function t2_add_account(string $email, string $name, string $role = 'task'): string {
    if (!in_array($role, ['task','coordinator'], true)) return 'Invalid account role.';
    $email = t2_email($email); $name = t2_text($name, 120);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '') return 'Enter a valid email and name.';
    return t2_mutate(function (&$d) use ($email, $name, $role) {
        if (p2_by_login($email) !== null || isset($d['accounts'][$email])) return 'This email is already registered.';
        $d['accounts'][$email] = ['name' => $name, 'active' => true, 'role' => $role, 'created_at' => date('c')];
        return $role === 'coordinator' ? 'Coordinator account created. They can request a sign-in link at /coordination/.' : 'Task-only account created. They can request a sign-in link from the partner login page.';
    });
}
function t2_toggle_account(string $email, bool $active): string {
    return t2_mutate(function (&$d) use ($email, $active) {
        if (!isset($d['accounts'][$email]) || ($active && p2_by_login($email) !== null)) return 'Account not available.';
        $d['accounts'][$email]['active'] = $active;
        // Revoke every existing sign-in link and session when disabled.
        if (!$active) $d['tokens'] = array_filter($d['tokens'], fn($t) => ($t['email'] ?? '') !== $email);
        return $active ? 'Task-only access enabled.' : 'Task-only access disabled; sessions revoked.';
    });
}
function t2_prune(array &$d): void {
    $d['tokens'] = array_filter($d['tokens'], fn($t) => ($t['expires'] ?? 0) > time());
}
function t2_issue_link(string $email): ?string {
    return t2_mutate(function (&$d) use ($email) {
        if (!t2_account_active($d, $email)) return null;
        t2_prune($d);
        // Only the latest link is valid.
        $d['tokens'] = array_filter($d['tokens'], fn($t) => !(($t['email'] ?? '') === $email && ($t['kind'] ?? '') === 'login'));
        $token = bin2hex(random_bytes(32));
        $d['tokens'][hash('sha256', $token)] = ['email' => $email, 'kind' => 'login', 'expires' => time() + 1800];
        return $token;
    });
}
function t2_consume_link(string $token, bool $coordOnly = false): ?string {
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return null;
    return t2_mutate(function (&$d) use ($token, $coordOnly) {
        t2_prune($d);
        $key = hash('sha256', $token); $t = $d['tokens'][$key] ?? [];
        if (($t['kind'] ?? '') !== 'login' || !t2_account_active($d, $t['email'] ?? '') || ($coordOnly && !t2_coordinator_active($d, $t['email'] ?? ''))) return null;
        unset($d['tokens'][$key]);
        $session = bin2hex(random_bytes(32));
        $d['tokens'][hash('sha256', $session)] = ['email' => $t['email'], 'kind' => 'session', 'expires' => time() + 7 * 86400];
        return $session;
    });
}
function t2_session_identity(string $token): ?string {
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return null;
    $d = t2_read(); $t = $d['tokens'][hash('sha256', $token)] ?? [];
    if (($t['kind'] ?? '') !== 'session' || ($t['expires'] ?? 0) <= time() || !t2_account_active($d, $t['email'] ?? '')) return null;
    return $t['email'];
}
function t2_revoke(string $token): void {
    if (preg_match('/^[a-f0-9]{64}$/D', $token)) t2_mutate(function (&$d) use ($token) { unset($d['tokens'][hash('sha256', $token)]); });
}
function t2_cookie(string $token, int $expiry): void {
    setcookie(T2_COOKIE, $token, ['expires' => $expiry, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
}
function t2_csrf(string $token): string { return hash_hmac('sha256', 'internal-task-csrf|' . $token, wo_key()); }
function t2_send_login(string $email): void {
    if (!t2_account_active(t2_read(), $email)) return;
    $token = t2_issue_link($email);
    if ($token === null) return;
    $coord = t2_coordinator_active(t2_read(), $email);
    $link = ($coord ? 'https://estreet.jp/coordination/' : w2_cfg()['portal_url']) . '?tk=' . rawurlencode($token);
    // No assignment content or client information is sent by email.
    $html = '<p>Sign in to your eStreet tasks. This link expires in 30 minutes and can only be used once.</p><p><a href="' . e($link) . '">Open Tasks · タスクを開く</a></p>';
    w2_mail($email, 'Sign in to eStreet! Tasks / ログイン', $html, "Open your assigned tasks:\n$link\nOne use, 30 minutes.", [], '', 'eStreet! Tasks');
}

function t2_task_fields(array $post): ?array {
    $title = t2_text($post['title'] ?? '', 180); $details = t2_text($post['details'] ?? '', 5000);
    $due = t2_text($post['due'] ?? '', 10); $priority = t2_text($post['priority'] ?? '', 16);
    $assignee = t2_email($post['assignee'] ?? '');
    if ($title === '' || !t2_valid_date($due) || !isset(T2_PRIORITY[$priority])) return null;
    return ['title' => $title, 'details' => $details, 'due' => $due, 'priority' => $priority, 'assignee' => $assignee];
}
function t2_admin_save(array $post): string {
    $f = t2_task_fields($post);
    if ($f === null) return 'Enter a title, valid deadline and priority.';
    return t2_mutate(function (&$d) use ($f, $post) {
        if (!isset(t2_people($d)[$f['assignee']])) return 'Select an available assignee.';
        $id = t2_text($post['id'] ?? '', 32);
        if ($id === '') {
            $id = bin2hex(random_bytes(16));
            $d['tasks'][$id] = $f + ['id' => $id, 'status' => 'todo', 'result' => '', 'rev' => 1, 'created_at' => date('c'), 'updated_at' => date('c')];
            return 'Task assigned.';
        }
        $old = $d['tasks'][$id] ?? null;
        if (!$old || (string)$old['rev'] !== ($post['rev'] ?? null)) return 'Task changed. Reload before editing.';
        if ($old['assignee'] !== $f['assignee']) {
            // Never expose the prior person's notes to a new assignee.
            $old['result'] = ''; $old['status'] = 'todo';
        }
        $d['tasks'][$id] = array_merge($old, $f, ['rev' => $old['rev'] + 1, 'updated_at' => date('c')]);
        return 'Task saved.';
    });
}
function t2_admin_status(string $id, string $rev, string $status): string {
    if (!in_array($status, ['todo', 'cancelled', 'upcoming'], true)) return 'Invalid action.';
    return t2_mutate(function (&$d) use ($id, $rev, $status) {
        $t = $d['tasks'][$id] ?? null;
        if (!$t || (string)$t['rev'] !== $rev) return 'Task changed. Reload before editing.';
        $d['tasks'][$id]['status'] = $status;
        // Park without a deadline. Explicitly starting a parked task makes it due today.
        if ($status === 'upcoming') $d['tasks'][$id]['due'] = '';
        elseif ($status === 'todo' && ($t['status'] === 'upcoming' || !t2_valid_date($t['due']))) $d['tasks'][$id]['due'] = date('Y-m-d');
        $d['tasks'][$id]['rev']++; $d['tasks'][$id]['updated_at'] = date('c');
        return $status === 'upcoming' ? 'Task moved to upcoming.' : ($status === 'cancelled' ? 'Task cancelled.' : 'Task reopened.');
    });
}
function t2_worker_save(string $em, bool $support, array $post): bool {
    $id = t2_text($post['id'] ?? '', 32); $status = t2_text($post['status'] ?? '', 20); $result = t2_text($post['result'] ?? '', 5000);
    if (!in_array($status, ['todo', 'doing', 'blocked', 'done'], true) || ($status === 'done' && $result === '')) return false;
    return t2_mutate(function (&$d) use ($em, $support, $id, $status, $result, $post) {
        $t = $d['tasks'][$id] ?? null;
        if (!t2_access($d, $em, $support) || !$t || $t['assignee'] !== $em || in_array($t['status'], ['cancelled', 'done', 'upcoming'], true) || (string)$t['rev'] !== ($post['rev'] ?? null)) return false;
        $d['tasks'][$id] = array_merge($t, ['status' => $status, 'result' => $result, 'rev' => $t['rev'] + 1, 'updated_at' => date('c')]);
        return true;
    });
}
function t2_for_person(array $d, string $em, bool $support): array {
    if (!t2_access($d, $em, $support)) return [];
    return array_values(array_filter($d['tasks'], fn($t) => $t['assignee'] === $em));
}
function t2_sorted(array $tasks): array {
    $rank = ['urgent' => 0, 'high' => 1, 'normal' => 2];
    usort($tasks, function ($a, $b) use ($rank) {
        $groupA = [in_array($a['status'], ['cancelled','done'], true), $rank[$a['priority']] ?? 3];
        $groupB = [in_array($b['status'], ['cancelled','done'], true), $rank[$b['priority']] ?? 3];
        return ($groupA <=> $groupB)
            ?: strcmp($b['created_at'] ?? '', $a['created_at'] ?? '')
            ?: strcmp($b['updated_at'] ?? '', $a['updated_at'] ?? '')
            ?: strcmp($a['due'] ?? '', $b['due'] ?? '')
            ?: strcmp($a['id'] ?? '', $b['id'] ?? '');
    });
    return $tasks;
}
function t2_options(array $values, string $selected): string {
    $s = '';
    foreach ($values as $key => $label) $s .= '<option value="' . e((string)$key) . '"' . ((string)$key === $selected ? ' selected' : '') . '>' . e($label) . '</option>';
    return $s;
}
function t2_hidden(array $values): string {
    $s = '';
    foreach ($values as $key => $value) $s .= '<input type="hidden" name="' . e((string)$key) . '" value="' . e((string)$value) . '">';
    return $s;
}
function t2_badges(array $t): string {
    $overdue = $t['due'] !== '' && $t['due'] < date('Y-m-d') && !in_array($t['status'], ['done', 'cancelled', 'upcoming'], true);
    return ui_chip(T2_STATUS[$t['status']], $t['status'] === 'done' ? 'green' : ($t['status'] === 'blocked' ? 'amber' : 'grey'))
        . ' ' . ui_chip(T2_PRIORITY[$t['priority']], $t['priority'] === 'urgent' ? 'red' : ($t['priority'] === 'high' ? 'amber' : 'grey'))
        . ' ' . ui_chip($t['due'] === '' ? 'Not scheduled' : 'Due ' . $t['due'] . ' JST' . ($overdue ? ' · Overdue' : ''), $overdue ? 'red' : 'grey');
}
function t2_task_scope(array $t,string $today):string {
    if (in_array($t['status'],['done','cancelled'],true)) return 'history';
    if ($t['status']==='upcoming' || $t['due']>$today) return 'upcoming';
    return 'today';
}
function t2_worker_page(string $em, bool $support, string $csrf, string $url, bool $readOnly = false, bool $compact = false, string $selected = '', string $scope = 'all'): string {
    $tasks = t2_sorted(t2_for_person(t2_read(), $em, $support));
    $s = '<section class="hero"><div class="eyebrow">Internal tasks · タスク</div><h1>My tasks</h1><div class="sub">Your assignments only. · 自分の担当タスクのみ</div></section>';
    if ($compact && in_array($scope,['today','upcoming','history'],true)) {
        $today=date('Y-m-d'); $scopes=['today'=>'Today','upcoming'=>'Upcoming','history'=>'History'];
        $s.='<nav aria-label="Task views" style="display:flex;gap:8px;flex-wrap:wrap;margin:14px 0">';
        foreach ($scopes as $k=>$label) {
            $count=count(array_filter($tasks,fn($t)=>t2_task_scope($t,$today)===$k));
            $s.='<a class="b'.($scope===$k?' k':'').'" href="'.e($url.'&scope='.$k).'">'.e($label).' · '.$count.'</a>';
        }
        $s.='</nav>';
        $url.='&scope='.$scope;
        $tasks=array_values(array_filter($tasks,fn($t)=>t2_task_scope($t,$today)===$scope));
    }
    if (!$tasks) return $s . ui_card('list', 'No assignments in this view', '', ui_empty('list', 'You are all caught up.'));
    if ($compact && $selected !== '') {
        $matches = array_values(array_filter($tasks, fn($t) => $t['id'] === $selected));
        if ($matches) {
            $tasks = $matches;
            $s = '<p><a class="b" href="' . e($url) . '">← Back to tasks · タスク一覧へ</a></p>';
            $url .= '&task=' . rawurlencode($selected);
        } else {
            $selected = '';
            $s .= '<p class="callout">This task is unavailable. Please choose from your assignments below.</p>';
        }
    }
    if ($compact && $selected === '') {
        foreach ($tasks as $t) {
            $href = $url . '&task=' . rawurlencode($t['id']);
            $body = '<p>' . t2_badges($t) . '</p><a class="b" href="' . e($href) . '" aria-label="' . e('Open task: ' . $t['title']) . '">Open task →</a>';
            $s .= ui_card('list', $t['title'], 'Updated ' . e(substr($t['updated_at'], 0, 10)), $body);
        }
        return $s;
    }
    foreach ($tasks as $t) {
        $body = '<p>' . t2_badges($t) . '</p><p style="white-space:pre-wrap;overflow-wrap:anywhere">' . e($t['details']) . '</p>';
        if ($readOnly || in_array($t['status'], ['done', 'cancelled','upcoming'], true)) {
            $body .= '<h3>Result · 結果</h3><p style="white-space:pre-wrap;overflow-wrap:anywhere">' . e($t['result']) . '</p>';
        } else {
            $statuses = array_intersect_key(T2_STATUS, array_flip(['todo','doing','blocked','done']));
            $body .= '<form method="post" action="' . e($url) . '">' . t2_hidden(['act'=>'task_update','csrf'=>$csrf,'id'=>$t['id'],'rev'=>$t['rev']])
                . '<label>Status · 状態<select name="status">' . t2_options($statuses, $t['status']) . '</select></label><label>Notes / result · メモ・結果<textarea name="result" rows="4" maxlength="5000" placeholder="Required when completing a task">' . e($t['result']) . '</textarea></label><button class="k" type="submit">Save update · 保存</button></form>';
        }
        // ui_card escapes the title; the body escapes user-originated text explicitly.
        $s .= ui_card('list', $t['title'], 'Updated ' . e(substr($t['updated_at'], 0, 10)), $body);
    }
    return $s;
}
/** Explicit admin selection, stored privately; an empty owner disables automatic offers. */
function t2_dispatch_settings(array $d):array {
    $cfg=$d['dispatch_settings']??[];
    $em=t2_email($cfg['operator']??'');
    $active=$em!==''&&t2_coordinator_active($d,$em);
    return ['operator'=>$active?$em:'','enabled_at'=>$active&&is_int($cfg['enabled_at']??null)?$cfg['enabled_at']:0,
        'auto_offer'=>$active&&!empty($cfg['auto_offer'])];
}
function t2_dispatch_save(array $post):string {
    $em=t2_email($post['operator']??'');
    $auto=($post['auto_offer']??'')==='1';
    return t2_mutate(function(&$d)use($em,$auto){
        if($em!==''&&!t2_coordinator_active($d,$em))return 'Select an active coordinator.';
        if($em===''&&$auto)return 'Choose an escalation coordinator before enabling offers.';
        $previous=t2_dispatch_settings($d);
        $d['dispatch_settings']=['operator'=>$em,'auto_offer'=>$auto,'enabled_at'=>$em===''?0:($previous['operator']===$em&&$previous['enabled_at']>0&&$previous['auto_offer']===$auto?$previous['enabled_at']:time())];
        return 'Express dispatch settings saved.';
    });
}
function t2_dispatch_card(array $d,string $url,string $csrf):string {
    $cfg=t2_dispatch_settings($d);$opts='<option value="">Admin only (automatic offers off)</option>';
    foreach($d['accounts'] as $em=>$p)if(t2_coordinator_active($d,$em))$opts.='<option value="'.e($em).'"'.($cfg['operator']===$em?' selected':'').'>'.e($p['name']??$em).'</option>';
    return ui_card('phone','Express dispatch escalation','One urgent task per new unmatched express booking',
        '<form method="post" action="'.e($url).'">'.t2_hidden(['act'=>'task_dispatch_save','csrf'=>$csrf]).
        '<label>Escalation coordinator<select name="operator">'.$opts.'</select></label>'.
        '<label><input type="checkbox" name="auto_offer" value="1"'.($cfg['auto_offer']?' checked':'').'> Automatically offer Express 1R/1K, paid ¥23,650, for ¥11,000 including travel, only to qualified calendar-available partners.</label>'.
        '<p class="muted">No eligible partner or no approved price: escalate by five minutes. If offers are sent but no partner accepts: escalate at ten minutes. Other prices require admin approval. New bookings only; existing payment capture unchanged.</p><button class="k">Save dispatch settings</button></form>');
}
function t2_admin_page(string $url, string $csrf): string {
    $d = t2_read(); $people = t2_people($d);
    $s = '<h1>Tasks</h1><p class="muted">Internal assignments are separate from projects, customer records and payouts.</p>';
    $accountForm = '<form method="post" action="' . e($url) . '">' . t2_hidden(['act'=>'task_account_create','csrf'=>$csrf])
        . '<label>Name<input type="text" name="name" maxlength="120" required></label><label>Email<input type="email" name="email" maxlength="254" required></label><label>Access role<select name="role"><option value="task">Assigned tasks only</option><option value="coordinator">Operations coordinator (eStreet projects + assigned tasks)</option></select></label><button class="k">Add account</button></form>';
    foreach ($d['accounts'] as $em => $p) {
        $active = !empty($p['active']);
        $preview = t2_coordinator_active($d,$em) ? '<a class="b" href="' . e(str_replace('&tab=tasks','',$url) . '&view_as=' . hash('sha256',$em) . '&tab=projects') . '">View as coordinator →</a>' : '';
        $accountForm .= '<div class="card p" style="margin-top:8px"><b>' . e($p['name']) . '</b><p class="muted" style="overflow-wrap:anywhere">' . e($em) . ' · ' . ($active ? 'Enabled' : 'Disabled') . ' · ' . (($p['role'] ?? 'task') === 'coordinator' ? 'Coordinator' : 'Task only') . '</p><form method="post" action="' . e($url) . '">' . t2_hidden(['act'=>'task_account_toggle','csrf'=>$csrf,'email'=>$em,'active'=>$active?'0':'1']) . '<button class="b">' . ($active ? 'Disable access' : 'Enable access') . '</button></form>' . $preview . '</div>';
    }
    $s .= ui_card('users', 'Independent coordinator and task accounts', 'Coordinator access is read-only for eStreet projects. No expenses or payouts.', $accountForm);
    $s .= t2_dispatch_card($d,$url,$csrf);
    if ($people) $s .= ui_card('plus', 'Assign a task', 'Deadline is Japan time', t2_admin_form($url, $csrf, $people));
    else $s .= '<p>Add a task-only account before assigning a task.</p>';
    foreach (t2_sorted(array_values($d['tasks'])) as $t) {
        $who = $people[$t['assignee']] ?? ($d['accounts'][$t['assignee']]['name'] ?? $t['assignee']);
        $body = '<p>' . t2_badges($t) . '</p><p><b>Assigned to:</b> ' . e($who) . '</p><p style="white-space:pre-wrap;overflow-wrap:anywhere">' . e($t['details']) . '</p><h3>Result</h3><p style="white-space:pre-wrap;overflow-wrap:anywhere">' . e($t['result']) . '</p>';
        $body .= '<details><summary>Edit task</summary>' . t2_admin_form($url, $csrf, $people, $t) . '</details>';
        $status = in_array($t['status'], ['done','cancelled','upcoming'], true) ? 'todo' : 'cancelled';
        $body .= '<form method="post" action="' . e($url) . '">' . t2_hidden(['act'=>'task_admin_status','csrf'=>$csrf,'id'=>$t['id'],'rev'=>$t['rev'],'status'=>$status]) . '<button class="b">' . ($status === 'todo' ? ($t['status']==='upcoming'?'Start today':'Reopen') : 'Cancel task') . '</button></form>';
        if (!in_array($t['status'],['done','upcoming'],true)) $body .= '<form method="post" action="' . e($url) . '">' . t2_hidden(['act'=>'task_admin_status','csrf'=>$csrf,'id'=>$t['id'],'rev'=>$t['rev'],'status'=>'upcoming']) . '<button class="b">Move to upcoming</button></form>';
        $s .= ui_card('list', $t['title'], 'Updated ' . e(substr($t['updated_at'], 0, 10)), $body);
    }
    return $s;
}
function t2_admin_form(string $url, string $csrf, array $people, array $t = []): string {
    return '<form method="post" action="' . e($url) . '">' . t2_hidden(['act'=>'task_admin_save','csrf'=>$csrf,'id'=>$t['id'] ?? '','rev'=>$t['rev'] ?? ''])
        . '<label>Task title<input type="text" name="title" required maxlength="180" value="' . e($t['title'] ?? '') . '"></label><label>Instructions<textarea name="details" rows="4" maxlength="5000">' . e($t['details'] ?? '') . '</textarea></label><label>Assignee<select name="assignee" required><option value="">Choose a person</option>' . t2_options($people, $t['assignee'] ?? '') . '</select></label><label>Due date (JST)<input type="date" name="due" required value="' . e($t['due'] ?? date('Y-m-d')) . '"></label><label>Priority<select name="priority">' . t2_options(T2_PRIORITY, $t['priority'] ?? 'normal') . '</select></label>'
        . (!empty($t) ? '<p class="muted">Changing the assignee resets the status and result.</p>' : '') . '<button class="k">' . (empty($t) ? 'Assign task' : 'Save task') . '</button></form>';
}
