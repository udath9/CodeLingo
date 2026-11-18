# Writing lessons and quizzes

Lessons live in `database/content/java-beginner/`. After editing, run from the repo root:

    php backend\bin\import-content.php

Re-running is safe: lessons are updated, and quizzes are rebuilt.

## Lesson file: `NN-some-name.md`

The number sets the lesson order.

    ---
    title: Loops
    xp: 10
    ---

    Markdown here (headings, lists, tables, ```java code blocks).

## Quiz file: `NN-some-name.quiz.md` (same name as its lesson)

    ---
    pass: 70
    ---

    ## single          (also: multi, fill, output)
    The question text (Markdown allowed).
    - [ ] wrong option
    - [x] right option
    explanation: Shown after the learner answers (may continue on the next lines).

- `single`: one `[x]` correct option, at least 2 options.
- `multi`: one or more `[x]` options. The learner must pick exactly the right set.
- `fill`: a typed answer. Write one `answer:` line per accepted answer.
- `output`: like `fill`, but also needs a fenced code block with the code to predict.
  Use `\n` inside an `answer:` line for a line break.
- Optional lines: `points: 2` (default 1), `case: sensitive` (default is case-insensitive).
- Typed answers are trimmed, and extra spaces at line ends are ignored.
- Aim for 4 to 6 questions per quiz with a mix of types.

## Exercise file: `NN-some-name.exercise.md`

`NN` is the number of the lesson it belongs to. A lesson can have several exercises.

    ---
    title: Grade
    xp: 30                    (default 25)
    difficulty: medium        (easy, medium or hard)
    must_not_use: Math.max    (optional, comma separated; used by the requirement check later)
    ---

    ### Task / ### Input / ### Output / ### Example   (Markdown; use ### inside, never ##)

    ## starter
    (a fenced java code block: the code the learner starts with)

    ## reference
    (a fenced java code block: ONE correct solution; learners never see it)

    ## test visible
    (a ```stdin block, then an ```expected block)

    ## test hidden boundary    (categories: typical, boundary, edge, tricky)
    (same two blocks. Hidden tests show only pass or fail and the category)

Rules: at least 5 tests, at least 2 of them hidden, at least 1 visible. Add `compare: tokens`
inside a test to ignore whitespace (other modes: exact, trim = default, float_tol).
Programs read input with `Scanner` on `System.in` and the class must be called `Main`.

**The code checker runs Java 13.** Do not use records, text blocks, `switch` with `->`,
or pattern `instanceof` in starter code, reference solutions or lesson examples.

After editing, import with `php backend\bin\import-content.php`, then check that every reference
solution passes its own tests with `php backend\bin\validate-exercises.php` (needs the code checker).