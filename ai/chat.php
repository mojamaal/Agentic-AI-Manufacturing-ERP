<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
$agent = array_key_exists(input($_GET, 'agent'), ai_agents()) ? input($_GET, 'agent') : 'orchestrator';
$pageTitle = 'AI Assistant';
$bodyClass = 'ai-page-body';
require __DIR__ . '/../includes/header.php';
?>
<div class="ai-page" data-ai-surface="page" data-agent="<?= e($agent) ?>">
  <aside class="ai-side">
    <div class="ai-side-top">
      <button type="button" class="ai-new" data-ai-new><?= icon('plus', 18) ?> New chat</button>
      <label class="ai-search"><?= icon('search', 17) ?><input type="search" data-ai-search placeholder="Search chats" aria-label="Search chats"></label>
    </div>
    <nav class="ai-history" data-ai-history aria-label="Chat history"></nav>
    <div class="ai-side-foot">
      <div class="ai-memory" data-ai-memory><span>Checking memory…</span></div>
      <button type="button" data-ai-forget>Forget what it remembers about me</button>
    </div>
  </aside>
  <section class="ai-main">
    <header class="ai-main-head">
      <button type="button" class="ai-icon" data-ai-sidebar title="Show or hide history" aria-label="Show or hide history"><?= icon('panel-left', 19) ?></button>
      <h1 data-ai-title>New chat</h1>
      <?php if ($agent !== 'orchestrator'): ?><span class="ai-agent-pill"><?= e(ai_agents()[$agent][0]) ?> agent</span><?php endif; ?>
      <?= ai_mode_picker() ?>
      <div class="ai-more">
        <button type="button" class="ai-icon" data-ai-more title="Chat options" aria-label="Chat options"><?= icon('more-horizontal', 19) ?></button>
        <div class="ai-menu" data-ai-moremenu hidden>
          <button type="button" data-do="rename">Rename</button>
          <button type="button" data-do="pin">Pin or unpin</button>
          <button type="button" data-do="delete">Delete chat</button>
        </div>
      </div>
    </header>
    <div class="ai-scroll" data-ai-scroll><?= ai_welcome() ?><div class="ai-thread" data-ai-thread></div></div>
    <div class="ai-main-foot">
      <?= ai_composer() ?>
      <div class="ai-disclaimer"><?= e(APP_NAME) ?> AI shows you every change before it happens (unless you allow it to act). Everything it does is logged. It can make mistakes, so check important details.</div>
    </div>
  </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
