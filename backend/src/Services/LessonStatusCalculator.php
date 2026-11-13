<?php

declare(strict_types=1);

namespace CodeLingo\Services;

/** Decides which lessons are completed, available or locked. */
final class LessonStatusCalculator
{
    /**
     * A lesson is available when the lesson before it is completed. The first lesson is always open.
     *
     * @param array<int,array<string,mixed>> $lessons rows in lesson order, each with a 'completed' value
     * @return array<int,array<string,mixed>> the same rows with a 'status': completed | available | locked
     */
    public static function annotate(array $lessons): array
    {
        $previousDone = true;

        foreach ($lessons as $i => $lesson) {
            $done = (bool) ($lesson['completed'] ?? false);

            if ($done) {
                $lessons[$i]['status'] = 'completed';
            } elseif ($previousDone) {
                $lessons[$i]['status'] = 'available';
            } else {
                $lessons[$i]['status'] = 'locked';
            }

            $previousDone = $done;
        }

        return $lessons;
    }
}