<?php
/** Markup shared by the docked copilot and the full chat page. */

function ai_suggestions(): array
{
    $all = [
        ['Give me today\'s factory briefing and the biggest problems', ''],
        ['Which orders are at risk of missing delivery?', 'tna.view'],
        ['Which materials are short for open orders?', 'mrp.view'],
        ['Which sewing lines are behind target and why?', 'mfg.view'],
        ['Show machine breakdowns and overdue maintenance', 'machines.view'],
        ['Which operators were absent today?', 'hr.view'],
        ['Which customer invoices are overdue?', 'invoices.view'],
    ];
    return array_slice(array_column(array_filter($all, fn($s) => $s[1] === '' || can($s[1])), 0), 0, 4);
}

function ai_mode_picker(): string
{
    $h = '<div class="ai-mode" data-ai-mode><button type="button" class="ai-mode-btn" aria-haspopup="true"><span class="ai-tag">Agent</span><span data-ai-mode-label>' . e(ai_modes()['ask'][0]) . '</span>' . icon('chevron-down', 14) . '</button><div class="ai-menu" hidden>';
    foreach (ai_modes() as $k => [$label, $desc]) $h .= '<button type="button" data-mode="' . e($k) . '"><b>' . e($label) . '</b><small>' . e($desc) . '</small></button>';
    return $h . '</div></div>';
}

function ai_welcome(): string
{
    $name = explode(' ', (string) current_user()['full_name'])[0];
    $hour = (int) date('G');
    $greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $h = '<div class="ai-welcome" data-ai-welcome><div class="ai-orb">' . icon('sparkles', 36) . '</div><h2>' . e("$greet, $name") . '</h2>'
        . '<p>Ask me about orders, materials, production, quality, people, machines or profit in plain English, Sinhala or Tamil. I show you exactly what I will do, and you approve it.</p><div class="ai-suggest">';
    foreach (ai_suggestions() as $s) $h .= '<button type="button" data-ai-ask="' . e($s) . '">' . e($s) . '</button>';
    $h .= '</div>';
    if (!ai_live()) $h .= '<div class="ai-datamode">' . icon('database', 14) . ' Data mode: no Gemini API key yet, so I answer a fixed set of questions.' . (can('settings.manage') ? ' <a href="' . e(app_url('/settings.php#ai')) . '">Add a key</a>' : '') . '</div>';
    return $h . '</div>';
}

function ai_composer(string $placeholder = ''): string
{
    $placeholder = $placeholder ?: 'Ask ' . APP_NAME . ' AI to find, explain, plan, prepare or create…';
    return '<form class="ai-composer" data-ai-form autocomplete="off"><div class="ai-chip-file" data-ai-filechip hidden></div>'
        . '<div class="ai-voice" data-ai-voice hidden><span data-ai-voice-status role="status" aria-live="polite"></span>'
        . '<select data-ai-voice-lang aria-label="Voice language"><option value="en-US">English</option><option value="si-LK">සිංහල</option><option value="ta-LK">தமிழ்</option></select>'
        . '<label><input type="checkbox" data-ai-voice-speak> Read replies aloud</label>'
        . '<button type="button" data-ai-voice-close aria-label="Close voice bar">&times;</button></div><div class="ai-composer-row">'
        . '<span class="ai-spark">' . icon('sparkles', 20) . '</span>'
        . '<textarea rows="1" data-ai-input placeholder="' . e($placeholder) . '" aria-label="Message the copilot" maxlength="6000"></textarea>'
        . '<input type="file" data-ai-file hidden accept=".pdf,.png,.jpg,.jpeg,.webp,.gif,.txt,.csv">'
        . '<button type="button" class="ai-icon" data-ai-attach title="Attach a buyer PO or tech pack" aria-label="Attach file">' . icon('paperclip', 19) . '</button>'
        . '<button type="button" class="ai-icon" data-ai-mic title="Voice command (Alt+V)" aria-label="Voice command">' . icon('mic', 19) . '</button>'
        . '<button type="submit" class="ai-send" title="Send" aria-label="Send">' . icon('arrow-up', 20) . '</button></div></form>';
}

/** The copilot docked at the bottom centre of every page. */
function ai_dock(): void
{
    if (!current_user() || str_ends_with((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/ai/chat.php')) return;
    echo '<div class="ai-dock no-print" id="aiDock" data-ai-surface="dock"><section class="ai-panel" data-ai-panel hidden aria-label="AI copilot">'
        . '<header class="ai-panel-head"><span class="ai-badge">' . icon('sparkles', 20) . '</span><div class="ai-panel-title"><b>' . e(APP_NAME) . ' AI</b>' . ai_mode_picker() . '</div>'
        . '<button type="button" class="ai-icon" data-ai-new title="New chat" aria-label="New chat">' . icon('plus', 18) . '</button>'
        . '<a class="ai-icon" data-ai-expand href="' . e(app_url('/ai/chat.php')) . '" title="Open full chat" aria-label="Open full chat">' . icon('maximize-2', 17) . '</a>'
        . '<button type="button" class="ai-icon" data-ai-close title="Minimise" aria-label="Minimise">' . icon('chevron-down', 19) . '</button></header>'
        . '<div class="ai-scroll" data-ai-scroll>' . ai_welcome() . '<div class="ai-thread" data-ai-thread></div></div></section>'
        . ai_composer() . '</div>';
}
