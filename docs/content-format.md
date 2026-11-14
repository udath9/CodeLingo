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