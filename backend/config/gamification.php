<?php

declare(strict_types=1);

/** All gamification and AI-limit numbers in one place, so they are easy to tune (spec sections 5.4 and 7.9). */
return [
    'xp_per_level'          => 100,   // level = floor(total_xp / 100) + 1
    'lesson_xp_default'     => 10,    // used when a lesson has no xp_reward of its own
    'quiz_pass_xp'          => 20,    // first pass of a quiz
    'quiz_perfect_bonus'    => 10,    // added when that first pass is 100%
    'exercise_hint_penalty' => 5,     // XP taken off an exercise for each AI hint
    'exercise_min_xp'       => 5,     // an exercise never pays less than this
    'leaderboard_size'      => 20,
    'leaderboard_timezone'  => 'Asia/Colombo', // the weekly board runs Monday 00:00 to Sunday here
    'default_timezone'      => 'Asia/Colombo',
    'calendar_days'         => 30,
    'recent_quiz_attempts'  => 10,

    // AI hint limits
    'hints_per_exercise_per_day' => 5,   // per learner
    'ai_calls_per_user_per_day'  => 30,  // real AI calls per learner
    'ai_cache_hours'             => 24,  // identical hint requests reuse a stored answer
    'hint_cooldown_seconds'      => 5,   // pause between hint requests
];