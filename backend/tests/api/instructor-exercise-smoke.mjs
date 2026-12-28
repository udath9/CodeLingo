// Smoke test for Instructor Coding Exercise & Test-Case Builder API.
// Run from the repo root:  node backend/tests/api/instructor-exercise-smoke.mjs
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

  const admin = new Client()
  r = await admin.call('POST', '/auth/login', {
    email: 'admin@codelingo.local',
    password: 'CodeLingo-dev-1',
  })
  check('admin logged in', r.status === 200)

  console.log('Role guards and seeded ownership')
  r = await learner.call('GET', '/instructor/lessons/2/exercises')
  check('learner blocked from /instructor/lessons/2/exercises (403)', r.status === 403)

  r = await instructor.call('GET', '/instructor/lessons/2/exercises')
  const seededEx = r.json?.data?.exercises?.[0]
  check(
    'instructor can list seeded lesson 2 exercises with can_edit=false',
    r.status === 200 && !!seededEx && seededEx.can_edit === false && (r.json?.data?.languages?.length ?? 0) >= 1
  )

  if (seededEx) {
    r = await instructor.call('PUT', `/instructor/exercises/${seededEx.id}`, { title: 'Hijacked' })
    check('instructor cannot edit admin-owned exercise (403)', r.status === 403)
  }

  console.log('Create temp path, lesson and draft exercise')
  r = await instructor.call('POST', '/instructor/paths', {
    title: `Ex Smoke Path ${stamp}`,
    description: 'Temporary path for exercise builder smoke test.',
    difficulty_level: 'beginner',
    is_published: true,
  })
  const pathId = r.json?.data?.path?.id
  check('temp path created', r.status === 201 && typeof pathId === 'number')

  r = await instructor.call('POST', '/instructor/lessons', {
    path_id: pathId,
    title: `Ex Smoke Lesson ${stamp}`,
    content_md: '## Exercise test\n\nTemporary lesson for exercise builder testing.',
    xp_reward: 10,
    is_published: true,
  })
  const lessonId = r.json?.data?.lesson?.id
  check('temp lesson created', r.status === 201 && typeof lessonId === 'number')

  r = await instructor.call('POST', '/instructor/exercises', {
    lesson_id: lessonId,
    title: `Double It ${stamp}`,
    instructions_md: 'Read an integer `n` and print `n * 2`.',
    starter_code: 'public class Main {\n    public static void main(String[] args) {\n    }\n}',
    difficulty: 'easy',
    xp_reward: 25,
    time_limit_ms: 5000,
    memory_limit_kb: 262144,
  })
  const exId = r.json?.data?.exercise?.id
  check(
    'POST /instructor/exercises creates unpublished draft (201)',
    r.status === 201 && typeof exId === 'number' && r.json?.data?.exercise?.is_published === false,
    JSON.stringify(r.json)
  )

  console.log('Publish guardrails (before Judge0)')
  r = await instructor.call('POST', `/instructor/exercises/${exId}/publish`, {})
  check('publish blocked without reference solution (409)', r.status === 409 && r.json?.error?.code === 'missing_reference')

  r = await instructor.call('POST', `/instructor/exercises/${exId}/validate-reference`, {})
  check('validate-reference blocked without reference solution (422)', r.status === 422)

  r = await instructor.call('PUT', `/instructor/exercises/${exId}`, {
    reference_solution: REFERENCE_JAVA,
  })
  check('PUT /instructor/exercises/{id} saves reference_solution (200)', r.status === 200 && r.json?.data?.checklist?.has_reference_solution === true)

  console.log('Test-case CRUD')
  r = await instructor.call('POST', `/instructor/exercises/${exId}/tests`, {
    stdin: '5',
    expected_stdout: '10',
    is_hidden: false,
    compare_mode: 'trim',
    category: 'typical',
    status: 'approved',
  })
  const t1 = r.json?.data?.test?.id
  check('test 1 created (visible, approved)', r.status === 201 && typeof t1 === 'number')

  r = await instructor.call('POST', `/instructor/exercises/${exId}/tests`, {
    stdin: '0',
    expected_stdout: '0',
    is_hidden: true,
    compare_mode: 'trim',
    category: 'boundary',
    status: 'approved',
  })
  const t2 = r.json?.data?.test?.id
  check('test 2 created (hidden, boundary, approved)', r.status === 201 && typeof t2 === 'number')

  r = await instructor.call('POST', `/instructor/exercises/${exId}/publish`, {})
  check('publish blocked with only 2 approved tests (409)', r.status === 409 && r.json?.error?.code === 'min_approved_tests')

  r = await instructor.call('POST', `/instructor/exercises/${exId}/tests`, {
    stdin: '-3',
    expected_stdout: '-6',
    is_hidden: true,
    compare_mode: 'trim',
    category: 'edge',
    status: 'draft',
  })
  const t3 = r.json?.data?.test?.id
  check('test 3 created as draft', r.status === 201 && r.json?.data?.checklist?.draft_count === 1)

  r = await instructor.call('PUT', `/instructor/tests/${t3}`, { status: 'approved' })
  check(
    'test 3 approved -> checklist meets_minimum=true',
    r.status === 200 && r.json?.data?.checklist?.approved_count === 3 && r.json?.data?.checklist?.meets_minimum === true
  )

  console.log('Sandbox validation & live publish (if Judge0 is online)')
  r = await instructor.call('POST', `/instructor/exercises/${exId}/validate-reference`, {})
  if (r.status === 503 && r.json?.error?.code === 'judge_unavailable') {
    console.log('  SKIP  Judge0 unavailable locally (503) — live validation/publish checks skipped')
  } else {
    check(
      'validate-reference passed all 3 tests via Judge0',
      r.status === 200 && r.json?.data?.validation?.passed === true && r.json?.data?.validation?.approved_passed === 3,
      JSON.stringify(r.json)
    )

    // Temporarily break expected output on t1 to confirm publish is blocked.
    await instructor.call('PUT', `/instructor/tests/${t1}`, { expected_stdout: '999' })
    r = await instructor.call('POST', `/instructor/exercises/${exId}/publish`, {})
    check(
      'publish blocked when reference fails an approved test',
      r.status === 200 && r.json?.data?.published === false,
      JSON.stringify(r.json)
    )

    // Restore expected output and publish.
    await instructor.call('PUT', `/instructor/tests/${t1}`, { expected_stdout: '10' })
    r = await instructor.call('POST', `/instructor/exercises/${exId}/publish`, {})
    check('publish succeeds once all approved tests pass', r.status === 200 && r.json?.data?.published === true, JSON.stringify(r.json))

    // Confirm learner never sees hidden test data or reference solution.
    r = await learner.call('GET', `/exercises/${exId}`)
    const learnerPayload = JSON.stringify(r.json)
    check(
      'learner exercise response leaks no reference_solution or hidden stdin',
      r.status === 200 && !learnerPayload.includes('reference_solution') && !learnerPayload.includes('-3')
    )

    // Cannot delete or demote below 3 approved tests while published.
    r = await instructor.call('DELETE', `/instructor/tests/${t3}`)
    check('cannot delete approved test below 3 while published (409)', r.status === 409)
    r = await instructor.call('PUT', `/instructor/tests/${t3}`, { status: 'draft' })
    check('cannot demote approved test below 3 while published (409)', r.status === 409)

    r = await instructor.call('POST', `/instructor/exercises/${exId}/unpublish`, {})
    check('unpublish succeeds (200)', r.status === 200 && r.json?.data?.exercise?.is_published === false)
  }

  console.log('Test delete, audit log and cleanup')
  r = await instructor.call('DELETE', `/instructor/tests/${t3}`)
  check('DELETE /instructor/tests/{id} works while draft (200)', r.status === 200)

  r = await admin.call('GET', `/admin/instructor-history?search=Double%20It%20${stamp}`)
  check('admin history recorded exercise/test events', r.status === 200 && (r.json?.data?.logs?.length ?? 0) >= 3)

  r = await instructor.call('DELETE', `/instructor/exercises/${exId}`)
  check('DELETE /instructor/exercises/{id} succeeds (200)', r.status === 200)

  r = await instructor.call('DELETE', `/instructor/paths/${pathId}`)
  check('temp path cleaned up (200)', r.status === 200)

  finish()
}

main().catch((err) => {
  console.error('Could not run the smoke test. Is Apache running?', err.message)
  process.exit(1)
})