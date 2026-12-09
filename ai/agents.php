<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
$user = current_user();
ai_monitor_maybe();
$issues = array_count_values(array_column(ai_insights_for($user), 'agent'));

$pageTitle = 'AI Agents';
require __DIR__ . '/../includes/header.php';
page_header('AI agents', 'One copilot coordinates these specialists. Each can only see what your role can see, and changes wait for approval.',
    '<a class="btn btn-primary" href="' . e(app_url('/ai/chat.php')) . '">' . icon('sparkles', 16) . ' Open assistant</a>');
?>
<div class="grid grid-3">
  <?php foreach (ai_agents() as $key => [$label, $ico, $role]):
      $reads = array_filter(ai_tools(), fn($t) => $t[0] === $key && ai_allowed($user, $t[1]));
      $writes = array_filter(ai_action_types(), fn($t) => $t[0] === $key); ?>
    <div class="card ai-agent-card">
      <div class="ai-agent-head"><span class="ai-badge"><?= icon($ico, 20) ?></span><h3><?= e($label) ?></h3>
        <?php if (!empty($issues[$key])): ?><a class="badge badge-warning" href="<?= e(app_url('/ai/briefing.php?agent=' . $key)) ?>"><?= $issues[$key] ?> open</a><?php endif; ?></div>
      <p class="text-muted"><?= e($role) ?></p>
      <div class="ai-agent-tags">
        <?php foreach (array_keys($reads) as $t): ?><span><?= e(ucfirst(str_replace('_', ' ', $t))) ?></span><?php endforeach; ?>
        <?php foreach ($writes as $w): ?><span class="act" title="Needs approval"><?= e($w[1]) ?></span><?php endforeach; ?>
        <?php if (!$reads && !$writes): ?><span>Not available to your role</span><?php endif; ?>
      </div>
      <a class="btn btn-secondary btn-sm" href="<?= e(app_url('/ai/chat.php?agent=' . $key)) ?>"><?= icon('message-circle', 14) ?> Chat</a>
    </div>
  <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
