<?php

return [
    'paths' => [
        public_path('images'),
    ],

    'output' => public_path('images/responsive'),

    'source_root' => public_path('images'),

    'manifest' => resource_path('js/lib/responsive-images.json'),

    'widths' => [480, 960, 1280, 1920, 2560],

    'native_max_width' => 1920,

    'quality' => 82,

    'exclude' => [
        'og-*',
    ],
];
