<?php

declare(strict_types=1);

/** All gamification numbers in one place, so they are easy to tune (spec section 5.4). */
return [
    'xp_per_level'          => 100,   // level = floor(total_xp / 100) + 1
    'lesson_xp_default'     => 10,    // used when a lesson has no xp_reward of its own
    'quiz_pass_xp'          => 20,    // first pass of a quiz
    'quiz_perfect_bonus'    => 10,    // added when that first pass is 100%
    'exercise_hint_penalty' => 5,     // used in the coding-exercise phase
    'exercise_min_xp'       => 5,     // used in the coding-exercise phase
    'leaderboard_size'      => 20,
    'leaderboard_timezone'  => 'Asia/Colombo', // the weekly board runs Monday 00:00 to Sunday here
    'default_timezone'      => 'Asia/Colombo',
    'calendar_days'         => 30,
    'recent_quiz_attempts'  => 10,
];