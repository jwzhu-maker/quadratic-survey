<?php
// Native form target if a script has not loaded. Never echo submitted fields.
require_once __DIR__ . '/app/partials/public_layout.php';
http_response_code(400);
survey_notice('Nothing was submitted', 'This form needs JavaScript. Go back, enable scripts and reload the page to try again.');
