<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
$user = current_user();
$uid = (int) $user['id'];
$planner = can('planning.manage') || can('users.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = input($_POST, 'action');
    try {
        if ($action === 'approve' || $action === 'reject') {
            $c = ai_action_decide($user, input_int($_POST, 'id'), $action === 'approve');
            flash($c['status'] === 'failed' ? 'error' : 'success', $c['result'] ?: 'Proposal rejected.');
        } elseif ($action === 'add') {
            $title = mb_substr(input($_POST, 'title'), 0, 180);
            if ($title === '') throw new RuntimeException('Enter what needs to be done.');
            db()->prepare('INSERT INTO tasks (title, detail, department, priority, assigned_to, due_date, created_by) VALUES (?,?,?,?,?,?,?)')
                ->execute([$title, input($_POST, 'detail') ?: null, input($_POST, 'department') ?: null, in_array(input($_POST, 'priority'), ['normal', 'high', 'urgent'], true) ? input($_POST, 'priority') : 'normal',
                    input_int($_POST, 'assigned_to') ?: null, input_date($_POST, 'due_date'), $uid]);
            flash('success', 'Task added.');
        } elseif ($action === 'status' && in_array(input($_POST, 'status'), ['open', 'in_progress', 'done'], true)) {
            $s = db()->prepare('UPDATE tasks SET status = ? WHERE id = ?' . ($planner ? '' : " AND (assigned_to = $uid OR created_by = $uid)"));
            $s->execute([input($_POST, 'status'), input_int($_POST, 'id')]);
        }
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    }
    redirect('/ai/tasks.php');
}

$actions = [];
foreach (mfg_fetch("SELECT id, user_id, type FROM ai_actions ORDER BY status = 'pending' DESC, id DESC LIMIT 100") as $a) {
    if ((int) $a['user_id'] !== $uid && !ai_may_decide($user, $a)) continue;
    $actions[] = ai_action_card($user, (int) $a['id']);
}
$pending = array_values(array_filter($actions, fn($a) => $a['status'] === 'pending'));
$decided = array_slice(array_values(array_filter($actions, fn($a) => $a['status'] !== 'pending')), 0, 15);
$tasks = mfg_fetch('SELECT t.*, u.full_name AS assignee FROM tasks t LEFT JOIN users u ON u.id = t.assigned_to ' . ($planner ? '' : "WHERE t.assigned_to = $uid OR t.created_by = $uid OR t.assigned_to IS NULL ")
    . "ORDER BY t.status = 'done', FIELD(t.priority,'urgent','high','normal'), t.due_date IS NULL, t.due_date, t.id DESC LIMIT 100");
$people = mfg_fetch('SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name');

$pageTitle = 'Tasks & approvals';
require __DIR__ . '/../includes/header.php';
page_header('Tasks & approvals', 'Changes proposed by the copilot wait here until someone with permission decides.');
?>
<div class="card mb-4">
  <div class="card-head"><h3><?= icon('shield-check', 17) ?> Waiting for a decision</h3><span class="text-muted"><?= count($pending) ?></span></div>
  <?php if (!$pending): ?><?= empty_state('check-circle-2', 'No proposals waiting') ?><?php endif; ?>
  <?php foreach ($pending as $a): ?>
    <article class="ai-issue">
      <span class="icon-tile purple"><?= icon('sparkles', 18) ?></span>
      <div class="ai-issue-body"><b><?= e($a['title']) ?></b><div class="ai-pre"><?= e($a['summary']) ?></div><small><?= e($a['label']) ?> · asked by <?= e($a['requested_by']) ?> · <?= e(fmt_date($a['created_at'])) ?></small></div>
      <form method="post" class="ai-issue-actions"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $a['id'] ?>">
        <?php if ($a['can_decide']): ?><button class="btn btn-primary btn-sm" name="action" value="approve">Approve</button><?php else: ?><span class="text-muted text-sm">Needs an approver</span><?php endif; ?>
        <button class="btn btn-secondary btn-sm" name="action" value="reject">Reject</button></form>
    </article>
  <?php endforeach; ?>
</div>

<div class="card mb-4">
  <div class="card-head"><h3><?= icon('list-checks', 17) ?> Department tasks</h3></div>
  <form method="post" class="ai-task-add"><?= csrf_field() ?><input type="hidden" name="action" value="add">
    <input class="form-control sm" name="title" placeholder="New task…" required maxlength="180">
    <input class="form-control sm" name="department" placeholder="Department">
    <select class="form-control sm" name="assigned_to"><option value="">Anyone</option><?php foreach ($people as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['full_name']) ?></option><?php endforeach; ?></select>
    <select class="form-control sm" name="priority"><option value="normal">Normal</option><option value="high">High</option><option value="urgent">Urgent</option></select>
    <input class="form-control sm" type="date" name="due_date">
    <button class="btn btn-primary btn-sm">Add</button>
  </form>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Task</th><th>Department</th><th>Assigned</th><th>Due</th><th>Priority</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($tasks as $t): ?>
    <tr>
      <td><b><?= e($t['title']) ?></b><?php if ($t['detail']): ?><div class="text-muted text-sm"><?= e($t['detail']) ?></div><?php endif; ?><?php if ($t['source'] === 'copilot'): ?><span class="badge badge-purple">AI</span><?php endif; ?></td>
      <td><?= e($t['department'] ?: '—') ?></td><td><?= e($t['assignee'] ?: 'Anyone') ?></td>
      <td><?= $t['due_date'] ? due_chip($t['due_date'], $t['status'] === 'done') : '—' ?></td>
      <td><?= priority_badge($t['priority']) ?></td>
      <td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
        <select class="form-control sm" name="status" onchange="this.form.submit()"><?php foreach (['open' => 'Open', 'in_progress' => 'In progress', 'done' => 'Done'] as $k => $v): ?><option value="<?= $k ?>" <?= $t['status'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></form></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$tasks): ?><tr><td colspan="6" class="text-muted">No tasks yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</div>

<?php if ($decided): ?>
<div class="card">
  <div class="card-head"><h3><?= icon('history', 17) ?> Recent copilot actions</h3></div>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Action</th><th>Asked by</th><th>Status</th><th>Result</th></tr></thead><tbody>
  <?php foreach ($decided as $a): ?><tr><td><?= $a['url'] ? '<a class="link" href="' . e($a['url']) . '">' . e($a['title']) . '</a>' : e($a['title']) ?></td><td><?= e($a['requested_by']) ?></td><td><?= status_badge($a['status']) ?></td><td><?= e($a['result'] ?: '—') ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
