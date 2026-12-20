<?php
return [
    'origins' => explode(',', env('REVERB_ORIGINS','localhost,127.0.0.1')),
    'port' => (int) env('WS_PUBLIC_PORT', 8091),
];
