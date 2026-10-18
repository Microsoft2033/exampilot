<?php

return [
    'tesseract_binary' => env('TESSERACT_BINARY', 'tesseract'),
    'language' => env('TESSERACT_LANGUAGE', 'eng'),
    'page_segmentation_mode' => (int) env('TESSERACT_PAGE_SEGMENTATION_MODE', 6),
    'timeout' => (int) env('TESSERACT_TIMEOUT', 20),
];
