// Smoke test for coding exercises, against the REAL code checker (Judge0).
// Needs: Apache + MySQL running, content imported, JUDGE0_URL and JUDGE0_TOKEN in backend/.env,
// and the Judge0 server started with your IP allowed in its security group.
// Run from the repo root:  node backend/tests/api/exercise-smoke.mjs
// Uses the "Greeting" exercise of lesson 2 (database/content/java-beginner/02-greeting.exercise.md).
import { Client, check, finish, sleep, takeQuiz } from './lib.mjs'

const GAP = 3300 // the server allows one run or submit every 3 seconds per learner

const CODE = {
  plus: `import java.util.Scanner;
public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        String name = in.nextLine();
        System.out.println("Hello, " + name + "!");
    }
}`,
  printf: `import java.util.Scanner;
public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        String name = in.nextLine();
        System.out.printf("Hello, %s!%n", name);
    }
}`,
  parts: `import java.util.Scanner;
public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        String name = in.nextLine();
        System.out.print("Hello, ");
        System.out.print(name);
        System.out.println("!");
    }
}`,
  hardcoded: `public class Main { public static void main(String[] args) { System.out.println("Hello, Sam!"); } }`,
  nextOnly: `import java.util.Scanner;
public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        String name = in.next();
        System.out.println("Hello, " + name + "!");
    }
}`,
  broken: `public class Main { oops }`,
}

async function main() {
  const stamp = Date.now()
  const learner = new Client()
  const other = new Client()

  let r = await new Client().call('GET', '/exercises/1')
  check('exercises need a login (401)', r.status === 401)

  r = await learner.call('POST', '/auth/register', {
    name: 'Code Runner',
    display_name: `runner${stamp}`,
    email: `runner${stamp}@example.com`,
    password: 'Runner-Test-123',
  })
  check('registered and logged in', r.status === 201, JSON.stringify(r.json))
  await other.call('POST', '/auth/register', {
    name: 'Other Person',
    display_name: `other${stamp}`,
    email: `other${stamp}@example.com`,
    password: 'Other-Test-123',
  })

  // Unlock lesson 2 by passing the quiz of lesson 1.
  r = await learner.call('GET', '/paths')
  const pathId = r.json.data.paths[0].id
  r = await learner.call('GET', `/paths/${pathId}`)
  const lessons = r.json.data.lessons
  check('lesson 2 has one exercise', lessons[1].exercise_count === 1, JSON.stringify(lessons[1]))
  r = await takeQuiz(learner, lessons[0].quiz_id)
  check('quiz 1 passed, lesson 2 is open', r.json?.data?.lesson?.completed === true)

  r = await learner.call('GET', `/lessons/${lessons[1].id}`)
  const exerciseId = r.json?.data?.exercises?.[0]?.id
  check(
    'the lesson page lists its exercise',
    r.status === 200 && r.json.data.exercises.length === 1 && r.json.data.exercises[0].passed === false,
    JSON.stringify(r.json?.data?.exercises)
  )

  console.log('Reading the exercise')
  r = await learner.call('GET', `/exercises/${exerciseId}`)
  const body = JSON.stringify(r.json)
  const ex = r.json?.data
  check('GET /exercises/{id} works', r.status === 200 && ex?.exercise?.title === 'Greeting', body.slice(0, 200))
  check('2 example tests are visible and 3 are hidden', ex.visible_tests.length === 2 && ex.hidden_count === 3)
  check('the starter code is included', ex.exercise.starter_code.includes('Scanner'))
  check('no reference solution is ever sent', !body.includes('reference_solution') && !body.includes('+ name +'))
  check('hidden test data is never sent', !body.includes('Anne Marie') && !body.includes('Kasun'))
  check('nothing has been attempted yet', ex.my.attempts === 0 && ex.my.passed === false && ex.my.last_code === null)

  r = await learner.call('GET', `/exercises/${exerciseId + 1}`)
  check('the exercise of a locked lesson is refused (403)', r.status === 403 && r.json?.error?.code === 'lesson_locked')
  r = await other.call('GET', `/exercises/${exerciseId}`)
  check('a learner who has not unlocked it is refused (403)', r.status === 403)
  r = await learner.call('GET', '/exercises/99999999')
  check('an unknown exercise is 404', r.status === 404)

  console.log('Run: example tests only, no XP, nothing saved')
  const xpBefore = (await learner.call('GET', '/progress')).json.data.xp.total
  r = await learner.call('POST', `/exercises/${exerciseId}/run`, { code: CODE.plus })
  if (r.status === 503) {
    console.log('\n  The code checker is not reachable. Start the Judge0 server, allow your IP in its security group,')
    console.log('  and set JUDGE0_URL and JUDGE0_TOKEN in backend/.env. Then run this test again.')
    process.exit(1)
  }
  check('run answers 200', r.status === 200, JSON.stringify(r.json))
  check('both example tests pass', r.json.data.tests_passed === 2 && r.json.data.tests_total === 2 && r.json.data.passed === true)
  const first = r.json.data.results[0]
  check(
    'run shows input, expected and actual output',
    first.stdin === 'Sam' && first.expected_stdout === 'Hello, Sam!' && first.actual_stdout.trim() === 'Hello, Sam!'
  )
  check('a run gives no XP', (await learner.call('GET', '/progress')).json.data.xp.total === xpBefore)
  check('a run is not an attempt', (await learner.call('GET', `/exercises/${exerciseId}`)).json.data.my.attempts === 0)

  await sleep(GAP)
  r = await learner.call('POST', `/exercises/${exerciseId}/run`, { code: CODE.hardcoded })
  check('a hard-coded answer passes only 1 of the 2 examples', r.json?.data?.tests_passed === 1 && r.json.data.passed === false)

  console.log('Submit: wrong answers')
  r = await learner.call('POST', `/exercises/${exerciseId}/submit`, { code: '   ' })
  check('empty code is 422', r.status === 422 && !!r.json?.error?.fields?.code)
  r = await learner.call('POST', `/exercises/${exerciseId}/submit`, { code: 'x'.repeat(10241) })
  check('code over 10 KB is 422', r.status === 422)

  await sleep(GAP)
  r = await learner.call('POST', `/exercises/${exerciseId}/submit`, { code: CODE.hardcoded })
  check(
    'a hard-coded answer fails the hidden tests',
    r.status === 200 && r.json.data.attempt.status === 'failed' && r.json.data.attempt.tests_passed === 1,
    JSON.stringify(r.json)
  )
  const hiddenRows = r.json.data.results.filter((x) => x.hidden)
  check(
    'hidden tests only show pass or fail and a label',
    hiddenRows.length === 3 && hiddenRows.every((x) => Object.keys(x).sort().join(',') === 'category,hidden,passed')
  )
  check('hidden inputs and outputs never leak', !JSON.stringify(r.json).includes('Anne Marie'))
  check('a failed attempt pays nothing', r.json.data.rewards === null)

  await sleep(GAP)
  r = await learner.call('POST', `/exercises/${exerciseId}/submit`, { code: CODE.nextOnly })
  check(
    'using next() passes the examples but fails the hidden tests',
    r.json?.data?.attempt?.tests_passed === 3 && r.json.data.attempt.status === 'failed',
    JSON.stringify(r.json?.data?.attempt)
  )

  await sleep(GAP)
  r = await learner.call('POST', `/exercises/${exerciseId}/submit`, { code: CODE.broken })
  check('a compile error is reported with a message', typeof r.json?.data?.compile_error === 'string' && r.json.data.compile_error.includes('error'))
  check('every test shows the compile error', r.json.data.results.filter((x) => !x.hidden).every((x) => x.status === 'compile_error'))

  console.log('Submit: correct answers, written differently')
  await sleep(GAP)
  r = await learner.call('POST', `/exercises/${exerciseId}/submit`, { code: CODE.plus })
  check('the correct solution passes all 5 tests', r.json?.data?.attempt?.status === 'passed' && r.json.data.attempt.tests_passed === 5, JSON.stringify(r.json?.data?.attempt))
  const rewards = r.json.data.rewards
  check('25 XP are paid for the exercise', rewards?.events?.some((e) => e.type === 'exercise' && e.xp === 25), JSON.stringify(rewards))
  const names = (rewards?.new_badges ?? []).map((b) => b.name)
  check('First Bug Squashed and Persistent are earned', names.includes('First Bug Squashed') && names.includes('Persistent'), JSON.stringify(names))
  check('the lesson is not complete yet (the quiz is missing)', r.json.data.lesson.completed === false)

  await sleep(GAP)
  r = await learner.call('POST', `/exercises/${exerciseId}/submit`, { code: CODE.printf })
  check('a different correct solution passes too (printf)', r.json?.data?.attempt?.status === 'passed')
  check('XP is only paid once', (r.json?.data?.rewards?.xp_gained ?? 0) === 0)

  await sleep(GAP)
  r = await learner.call('POST', `/exercises/${exerciseId}/submit`, { code: CODE.parts })
  check('a third way to write it passes as well', r.json?.data?.attempt?.status === 'passed')
  const attemptId = r.json.data.attempt.id

  console.log('Limits and ownership')
  await sleep(GAP)
  const one = await learner.call('POST', `/exercises/${exerciseId}/submit`, { code: CODE.plus })
  const two = await learner.call('POST', `/exercises/${exerciseId}/submit`, { code: CODE.plus })
  check('a second submit within 3 seconds is blocked (429)', one.status === 200 && two.status === 429, `${one.status} ${two.status}`)

  r = await learner.call('GET', `/attempts/${attemptId}`)
  check('the owner can read an attempt again', r.status === 200 && r.json.data.results.length === 5, JSON.stringify(r.json).slice(0, 200))
  check('and it still hides the hidden tests', !JSON.stringify(r.json).includes('Anne Marie'))
  r = await other.call('GET', `/attempts/${attemptId}`)
  check("another learner can't read it (404)", r.status === 404)

  console.log('The lesson needs the quiz AND the exercise')
  r = await learner.call('GET', `/paths/${pathId}`)
  check('lesson 2 is still open, not completed', r.json.data.lessons[1].status === 'available')
  r = await takeQuiz(learner, lessons[1].quiz_id)
  check('passing the quiz now completes lesson 2', r.json?.data?.lesson?.completed === true)
  const types = (r.json?.data?.rewards?.events ?? []).map((e) => e.type)
  check('quiz XP and lesson XP are paid', types.includes('quiz') && types.includes('lesson'), JSON.stringify(types))
  r = await learner.call('GET', `/paths/${pathId}`)
  check('lesson 3 is unlocked', r.json.data.lessons[2].status === 'available')
  r = await learner.call('GET', '/progress')
  check('1 exercise is counted as passed', r.json.data.exercises.passed_count === 1)

  finish()
}

main().catch((err) => {
  console.error('Could not run the test. Is Apache running and the content imported?', err.message)
  process.exit(1)
})