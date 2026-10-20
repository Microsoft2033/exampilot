<?php

return [
    'tesseract_binary' => env('TESSERACT_BINARY', 'tesseract'),
    'language' => env('TESSERACT_LANGUAGE', 'eng'),
    'page_segmentation_mode' => (int) env('TESSERACT_PAGE_SEGMENTATION_MODE', 6),
    'timeout' => (int) env('TESSERACT_TIMEOUT', 20),
    'gemini_fallback_enabled' => (bool) env('OCR_GEMINI_FALLBACK_ENABLED', true),
    'gemini_daily_limit_per_user' => (int) env('OCR_GEMINI_DAILY_LIMIT_PER_USER', 3),
    'gemini_daily_limit_global' => (int) env('OCR_GEMINI_DAILY_LIMIT_GLOBAL', 100),
    'gemini_input_usd_per_million_tokens' => env('OCR_GEMINI_INPUT_USD_PER_MILLION_TOKENS'),
    'gemini_output_usd_per_million_tokens' => env('OCR_GEMINI_OUTPUT_USD_PER_MILLION_TOKENS'),
    'groq_fallback_enabled' => (bool) env('OCR_GROQ_FALLBACK_ENABLED', env('OCR_GEMINI_FALLBACK_ENABLED', true)),
    'groq_daily_limit_per_user' => (int) env('OCR_GROQ_DAILY_LIMIT_PER_USER', env('OCR_GEMINI_DAILY_LIMIT_PER_USER', 3)),
    'groq_daily_limit_global' => (int) env('OCR_GROQ_DAILY_LIMIT_GLOBAL', env('OCR_GEMINI_DAILY_LIMIT_GLOBAL', 100)),
    'groq_input_usd_per_million_tokens' => env('OCR_GROQ_INPUT_USD_PER_MILLION_TOKENS'),
    'groq_output_usd_per_million_tokens' => env('OCR_GROQ_OUTPUT_USD_PER_MILLION_TOKENS'),
];
