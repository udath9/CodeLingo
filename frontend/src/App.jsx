import { Route, Routes } from 'react-router-dom'
import AppLayout from './components/AppLayout.jsx'
import AdminAchievementsPage from './pages/admin/AdminAchievementsPage.jsx'
import AdminHome from './pages/admin/AdminHome.jsx'
import AdminInstructorHistoryPage from './pages/admin/AdminInstructorHistoryPage.jsx'
import AdminUsersPage from './pages/admin/AdminUsersPage.jsx'
import InstructorComposerPage from './pages/instructor/InstructorComposerPage.jsx'
import InstructorExerciseBuilderPage from './pages/instructor/InstructorExerciseBuilderPage.jsx'
import InstructorExercisesPage from './pages/instructor/InstructorExercisesPage.jsx'
import InstructorHome from './pages/instructor/InstructorHome.jsx'
import InstructorLessonEditorPage from './pages/instructor/InstructorLessonEditorPage.jsx'
import InstructorLessonsPage from './pages/instructor/InstructorLessonsPage.jsx'
import InstructorPathsPage from './pages/instructor/InstructorPathsPage.jsx'
import InstructorQuizBuilderPage from './pages/instructor/InstructorQuizBuilderPage.jsx'
import AchievementsPage from './pages/learner/AchievementsPage.jsx'
import ExercisePage from './pages/learner/ExercisePage.jsx'
import LeaderboardPage from './pages/learner/LeaderboardPage.jsx'
import LearnerHome from './pages/learner/LearnerHome.jsx'
import LessonPage from './pages/learner/LessonPage.jsx'
import ProfilePage from './pages/learner/ProfilePage.jsx'
import ProgressPage from './pages/learner/ProgressPage.jsx'
import QuizPage from './pages/learner/QuizPage.jsx'
import LandingPage from './pages/public/LandingPage.jsx'
import LoginPage from './pages/public/LoginPage.jsx'
import NotFoundPage from './pages/public/NotFoundPage.jsx'
import RegisterPage from './pages/public/RegisterPage.jsx'
import StatusPage from './pages/public/StatusPage.jsx'
import GuestRoute from './routes/GuestRoute.jsx'
import ProtectedRoute from './routes/ProtectedRoute.jsx'

const INSTRUCTOR_ROLES = ['instructor', 'admin']
const ADMIN_ROLES = ['admin']

export default function App() {
  return (
    <Routes>
      <Route element={<AppLayout />}>
        {/* Anyone */}
        <Route path="/" element={<LandingPage />} />
        <Route path="/status" element={<StatusPage />} />

        {/* Only when logged out */}
        <Route element={<GuestRoute />}>
          <Route path="/login" element={<LoginPage />} />
          <Route path="/register" element={<RegisterPage />} />
        </Route>

        {/* Must be logged in */}
        <Route element={<ProtectedRoute />}>
          <Route path="/learn" element={<LearnerHome />} />
          <Route path="/progress" element={<ProgressPage />} />
          <Route path="/achievements" element={<AchievementsPage />} />
          <Route path="/leaderboard" element={<LeaderboardPage />} />
          <Route path="/profile" element={<ProfilePage />} />
          <Route path="/lessons/:id" element={<LessonPage />} />
          <Route path="/quizzes/:id" element={<QuizPage />} />
          <Route path="/exercises/:id" element={<ExercisePage />} />
        </Route>

        {/* Instructors and admins */}
        <Route element={<ProtectedRoute roles={INSTRUCTOR_ROLES} />}>
          <Route path="/instructor" element={<InstructorHome />} />
          <Route path="/instructor/composer" element={<InstructorComposerPage />} />
          <Route path="/instructor/composer/:sessionId" element={<InstructorComposerPage />} />
          <Route path="/instructor/paths" element={<InstructorPathsPage />} />
          <Route path="/instructor/paths/:pathId/lessons" element={<InstructorLessonsPage />} />
          <Route
            path="/instructor/paths/:pathId/lessons/new"
            element={<InstructorLessonEditorPage />}
          />
          <Route
            path="/instructor/lessons/:lessonId/edit"
            element={<InstructorLessonEditorPage />}
          />
          <Route
            path="/instructor/lessons/:lessonId/quiz"
            element={<InstructorQuizBuilderPage />}
          />
          <Route
            path="/instructor/lessons/:lessonId/exercises"
            element={<InstructorExercisesPage />}
          />
          <Route
            path="/instructor/exercises/:exerciseId/edit"
            element={<InstructorExerciseBuilderPage />}
          />
        </Route>

        {/* Admins only */}
        <Route element={<ProtectedRoute roles={ADMIN_ROLES} />}>
          <Route path="/admin" element={<AdminHome />} />
          <Route path="/admin/achievements" element={<AdminAchievementsPage />} />
          <Route path="/admin/instructor-history" element={<AdminInstructorHistoryPage />} />
          <Route path="/admin/users" element={<AdminUsersPage />} />
        </Route>

        <Route path="*" element={<NotFoundPage />} />
      </Route>
    </Routes>
  )
}