<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (input($_POST, 'action') === 'check') {
        ai_monitor_run();
        flash('success', 'All agents have checked the latest records.');
    } else {
        $id = input_int($_POST, 'id');
        foreach (ai_insights_for($user) as $i) {
            if ((int) $i['id'] === $id) {
                db()->prepare("UPDATE ai_insights SET status = 'dismissed' WHERE id = ?")->execute([$id]);
                log_activity('insight_dismiss', 'Dismissed alert: ' . $i['title'], 'ai_insight', $id);
            }
        }
    }
    redirect('/ai/briefing.php' . (input($_GET, 'agent') ? '?agent=' . urlencode(input($_GET, 'agent')) : ''));
}

ai_monitor_maybe();
$agents = ai_agents();
$all = ai_insights_for($user);
$filter = array_key_exists(input($_GET, 'agent'), $agents) ? input($_GET, 'agent') : '';
$shown = $filter ? array_values(array_filter($all, fn($i) => $i['agent'] === $filter)) : $all;
$count = fn(string $s) => count(array_filter($all, fn($i) => $i['severity'] === $s));
$byAgent = array_count_values(array_column($all, 'agent'));

$pageTitle = 'AI Briefing';
require __DIR__ . '/../includes/header.php';
?>
<section class="ai-hero">
  <span class="ai-hero-icon"><?= icon('sparkles', 28) ?></span>
  <div class="ai-hero-text">
    <h1>Daily briefing, <?= e(date('j F Y', strtotime(app_today()))) ?></h1>
    <p><?= $count('critical') ?> critical, <?= $count('warning') ?> warning(s) and <?= $count('info') ?> note(s) from your agents.</p>
  </div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="check"><button class="btn ai-hero-btn"><?= icon('refresh-cw', 15) ?> Check now</button></form>
  <button type="button" class="btn ai-hero-btn" data-ai-open="Give me today's factory briefing and the biggest problems"><?= icon('message-circle', 15) ?> Brief me</button>
</section>

<div class="ai-filters">
  <a class="ai-filter <?= $filter ? '' : 'on' ?>" href="<?= e(app_url('/ai/briefing.php')) ?>">All agents</a>
  <?php foreach ($agents as $k => [$label]): if (empty($byAgent[$k])) continue; ?>
    <a class="ai-filter <?= $filter === $k ? 'on' : '' ?>" href="<?= e(app_url('/ai/briefing.php?agent=' . $k)) ?>"><?= e($label) ?> <span><?= $byAgent[$k] ?></span></a>
  <?php endforeach; ?>
</div>

<div class="card">
  <div class="card-head"><h3><?= icon('alert-triangle', 17) ?> Issues requiring attention</h3><span class="text-muted"><?= count($shown) ?></span></div>
  <?php if (!$shown): ?><?= empty_state('check-circle-2', 'Nothing needs your attention', 'The agents found no open issues for your role.') ?><?php endif; ?>
  <?php foreach ($shown as $i): $tone = ['critical' => 'red', 'warning' => 'amber', 'info' => 'blue'][$i['severity']]; ?>
    <article class="ai-issue">
      <span class="icon-tile <?= $tone ?>"><?= icon($agents[$i['agent']][1] ?? 'sparkles', 18) ?></span>
      <div class="ai-issue-body">
        <b><?= e($i['title']) ?></b>
        <div><?= e($i['detail']) ?></div>
        <small><?= e(($agents[$i['agent']][0] ?? $i['agent']) . ' agent') ?> · <?= $i['kind'] === 'prediction' ? 'Prediction' : 'Recorded fact' ?> · <?= e($i['recommendation']) ?></small>
      </div>
      <div class="ai-issue-actions">
        <button type="button" class="btn btn-primary btn-sm" data-ai-open="<?= e('Why is this a risk and what should we do: ' . $i['title']) ?>"><?= icon('sparkles', 14) ?> Ask AI</button>
        <a class="btn btn-secondary btn-sm" href="<?= e(app_url($i['url'])) ?>">Open</a>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $i['id'] ?>"><button class="btn btn-sm ai-dismiss">Dismiss</button></form>
      </div>
    </article>
  <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
