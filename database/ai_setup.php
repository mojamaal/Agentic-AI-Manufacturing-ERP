<?php
/** Creates config/ai.local.json (with a random memory token) if it does not exist.  php database/ai_setup.php */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Run from the command line.'); }
require_once __DIR__ . '/../includes/ai/config.php';
ai_config_save([]);
echo "config/ai.local.json ready. Add your Gemini API key there or in Settings > AI copilot.\n";
