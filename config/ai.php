<?php

return [
    // AI remains off until a provider, retention policy, terms, and credit policy are approved.
    'enabled' => (bool) env('AI_TUTOR_ENABLED', false),
    'provider' => env('AI_TUTOR_PROVIDER', 'groq'),
    'model' => env('AI_TUTOR_MODEL', 'qwen/qwen3.8-27b'),
    'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 4096),
    'task_max_output_tokens' => [
        'student_quiz' => (int) env('AI_STUDENT_QUIZ_MAX_OUTPUT_TOKENS', 16000),
    ],
    'required_entitlement' => 'ai.tutor',
    'free_student_tasks' => ['student_quiz'],
    'topic_credit_cost' => (int) env('AI_TUTOR_TOPIC_CREDIT_COST', 1),
    'tasks' => ['explain_mcq', 'give_hint', 'evaluate_theory', 'generate_practice', 'course_subject_planner', 'generate_study_guide', 'student_quiz', 'solve_theory', 'image_question', 'general_tutor', 'topic_tutor'],
    'generated_practice_ttl_minutes' => (int) env('AI_GENERATED_PRACTICE_TTL_MINUTES', 60),
    'limits' => [
        'requests_per_user_per_day' => (int) env('AI_MAX_REQUESTS_PER_USER_PER_DAY', 20),
        'requests_per_task_per_user_per_day' => (int) env('AI_MAX_REQUESTS_PER_TASK_PER_USER_PER_DAY', 10),
        'requests_per_user_per_minute' => (int) env('AI_MAX_REQUESTS_PER_USER_PER_MINUTE', 3),
        'concurrent_requests_per_user' => (int) env('AI_MAX_CONCURRENT_REQUESTS_PER_USER', 2),
        'requests_per_day' => (int) env('AI_MAX_REQUESTS_PER_DAY', 500),
        'max_input_characters' => (int) env('AI_MAX_INPUT_CHARACTERS', 8000),
    ],
    // External question APIs are denied to third-party AI unless their terms explicitly allow it.
    'external_content_ai_processing' => [
        'aloc' => false,
        'sdashapi' => false,
    ],
    // Provider adapters are added only after provider selection and terms review.
    'providers' => [
        'gemini' => [
            'adapter' => App\Providers\Ai\GeminiAiTutorProvider::class,
            'enabled' => filled(env('GEMINI_API_KEY')),
        ],
        'groq' => [
            'adapter' => App\Providers\Ai\GroqAiTutorProvider::class,
            'enabled' => filled(env('GROQ_API_KEY')),
        ],
    ],
];
