// Smoke test for Instructor AI test-case generation (Part 4A).
// Run from the repo root:  node backend/tests/api/instructor-ai-testgen-smoke.mjs
import { Client, check, finish } from './lib.mjs'

const REFERENCE_JAVA = `import java.util.Scanner;
public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        int n = in.nextInt();
        System.out.println(n * 2);
    }
}
`

async function main() {
  const stamp = Date.now()

  const learner = new Client()
  let r = await learner.call('POST', '/auth/login', {
    email: 'learner@codelingo.local',
    password: 'CodeLingo-dev-1',
  })
  check('learner logged in', r.status === 200)

  const instructor = new Client()
  r = await instructor.call('POST', '/auth/login', {
    email: 'instructor@codelingo.local',
    password: 'CodeLingo-dev-1',
  })
  check('instructor logged in', r.status === 200)

  console.log('Role & ownership guards')
  r = await learner.call('POST', '/instructor/exercises/1/generate-tests', { count: 4 })
  check('learner blocked from generate-tests (403)', r.status === 403)

  r = await instructor.call('POST', '/instructor/exercises/1/generate-tests', { count: 4 })
  check('instructor blocked from admin-owned exercise 1 (403)', r.status === 403)

  console.log('Create temp path, lesson and draft exercise')
  r = await instructor.call('POST', '/instructor/paths', {
    title: `AI TestGen Path ${stamp}`,
    description: 'Temporary path for AI testgen smoke test.',
    difficulty_level: 'beginner',
    is_published: false,
  })
  const pathId = r.json?.data?.path?.id
  check('temp path created', r.status === 201 && typeof pathId === 'number')

  r = await instructor.call('POST', '/instructor/lessons', {
    path_id: pathId,
    title: `AI TestGen Lesson ${stamp}`,
    content_md: '## Temp\n\nTemporary lesson for AI test generation.',
    xp_reward: 10,
    is_published: false,
  })
  const lessonId = r.json?.data?.lesson?.id
  check('temp lesson created', r.status === 201 && typeof lessonId === 'number')

  r = await instructor.call('POST', '/instructor/exercises', {
    lesson_id: lessonId,
    title: `Double Number ${stamp}`,
    instructions_md: 'Read one integer `n` (-1000 to 1000) from standard input and print `n * 2`.',
    starter_code: 'public class Main { public static void main(String[] args) {} }',
    difficulty: 'easy',
    xp_reward: 25,
  })
  const exId = r.json?.data?.exercise?.id
  check('draft exercise created without reference', r.status === 201 && typeof exId === 'number')

  r = await instructor.call('POST', `/instructor/exercises/${exId}/generate-tests`, { count: 4 })
  check('generate-tests rejected without reference solution (422)', r.status === 422)

  r = await instructor.call('PUT', `/instructor/exercises/${exId}`, {
    reference_solution: REFERENCE_JAVA,
  })
  check('reference solution saved', r.status === 200)

  r = await instructor.call('POST', `/instructor/exercises/${exId}/generate-tests`, { count: 99 })
  check('count over 15 rejected (422)', r.status === 422 && !!r.json?.error?.fields?.count)

  console.log('Live AI generation + Judge0 verification')
  r = await instructor.call('POST', `/instructor/exercises/${exId}/generate-tests`, {
    count: 4,
    io_notes: 'One integer per test on a single line. Negative numbers and zero are valid.',
  })

  if (
    r.status === 503 &&
    (r.json?.error?.code === 'ai_unavailable' || r.json?.error?.code === 'judge_unavailable')
  ) {
    console.log(`  SKIP  Live AI/Judge0 unavailable (${r.json.error.code}): ${r.json.error.message}`)
  } else {
    const data = r.json?.data
    check(
      'generate-tests returned 200 with created drafts',
      r.status === 200 && data?.created_count >= 1,
      JSON.stringify(r.json)
    )
    const first = data?.created_tests?.[0]
    check(
      'generated test is saved as source=ai_suggested and status=draft',
      first?.source === 'ai_suggested' && first?.status === 'draft'
    )
    check(
      'expected_stdout was computed accurately from reference solution',
      Number(first?.expected_stdout) === Number(first?.stdin.trim()) * 2,
      JSON.stringify(first)
    )
    check(
      'checklist counts generated tests as drafts until approved',
      data?.checklist?.draft_count >= data?.created_count
    )
  }

  console.log('Cleanup')
  r = await instructor.call('DELETE', `/instructor/paths/${pathId}`)
  check('temp path and exercise cleaned up (200)', r.status === 200)

  finish()
}

main().catch((err) => {
  console.error('Could not run the smoke test. Is Apache running?', err.message)
  process.exit(1)
})