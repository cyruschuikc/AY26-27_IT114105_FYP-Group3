package com.example.teambox_alpha;

import android.content.ContentValues;
import android.content.Context;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.database.sqlite.SQLiteOpenHelper;

public class TeamBoxMetaDBhelper extends SQLiteOpenHelper {

    public static final String DATABASE_NAME = "teambox_alpha_META.db";
    public static final int DATABASE_VERSION = 11;

    public TeamBoxMetaDBhelper(Context context) {
        super(context, DATABASE_NAME, null, DATABASE_VERSION);
    }

    @Override
    public void onConfigure(SQLiteDatabase db) {
        super.onConfigure(db);
        db.setForeignKeyConstraintsEnabled(true);
    }

    @Override
    public void onCreate(SQLiteDatabase db) {
        db.execSQL("CREATE TABLE IF NOT EXISTS users (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "username TEXT NOT NULL," +
                "email TEXT NOT NULL UNIQUE," +
                "password_hash TEXT NOT NULL," +
                "role TEXT NOT NULL CHECK (role IN ('teacher','student','admin'))," +
                "avatar_url TEXT," +
                "two_fa_enabled INTEGER NOT NULL DEFAULT 1" +
                ")");

        db.execSQL("CREATE TABLE IF NOT EXISTS teachers (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "user_id INTEGER NOT NULL UNIQUE," +
                "teacher_code TEXT NOT NULL UNIQUE," +
                "department TEXT DEFAULT 'Information Technology'," +
                "FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE" +
                ")");

        db.execSQL("CREATE TABLE IF NOT EXISTS courses (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "code TEXT NOT NULL UNIQUE," +
                "name TEXT NOT NULL," +
                "teacher_id INTEGER NOT NULL," +
                "semester TEXT," +
                "FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE" +
                ")");

        db.execSQL("CREATE TABLE IF NOT EXISTS classes (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "class_code TEXT NOT NULL UNIQUE," +
                "programme TEXT NOT NULL," +
                "year_level INTEGER NOT NULL," +
                "section TEXT NOT NULL," +
                "course_id INTEGER NOT NULL," +
                "teacher_id INTEGER NOT NULL," +
                "FOREIGN KEY (course_id) REFERENCES courses(id)," +
                "FOREIGN KEY (teacher_id) REFERENCES teachers(id)" +
                ")");

        db.execSQL("CREATE TABLE IF NOT EXISTS students (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "user_id INTEGER NOT NULL UNIQUE," +
                "student_number TEXT NOT NULL UNIQUE," +
                "major TEXT," +
                "grade_level INTEGER," +
                "class_id INTEGER," +
                "FOREIGN KEY (class_id) REFERENCES classes(id)," +
                "FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE" +
                ")");

        db.execSQL("CREATE TABLE IF NOT EXISTS projects (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "name TEXT NOT NULL," +
                "description TEXT," +
                "course_id INTEGER," +
                "class_id INTEGER," +
                "supervisor_id INTEGER NOT NULL," +
                "status TEXT DEFAULT 'Recruiting' CHECK (status IN ('Recruiting','Waiting_Send','Voting','Executing','Completed','Archived'))," +
                "start_date TEXT," +
                "end_date TEXT," +
                "progress INTEGER DEFAULT 0," +
                "allow_cross_class INTEGER NOT NULL DEFAULT 0," +
                "default_max_members INTEGER NOT NULL DEFAULT 4," +
                "FOREIGN KEY (class_id) REFERENCES classes(id)," +
                "FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL," +
                "FOREIGN KEY (supervisor_id) REFERENCES teachers(id)" +
                ")");

        db.execSQL("CREATE TABLE IF NOT EXISTS groups (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "project_id INTEGER NOT NULL," +
                "course_id INTEGER," +
                "name TEXT NOT NULL," +
                "topic TEXT," +
                "room_type TEXT NOT NULL DEFAULT 'team' CHECK (room_type IN ('team','chat_room'))," +
                "leader_id INTEGER," +
                "leader_student_id INTEGER," +
                "creator_id INTEGER," +
                "max_members INTEGER DEFAULT 4," +
                "progress INTEGER NOT NULL DEFAULT 0," +
                "status TEXT DEFAULT 'Executing' CHECK (status IN ('Recruiting','Waiting_Send','Voting','Executing','Completed','Active'))," +
                "created_at TEXT DEFAULT CURRENT_TIMESTAMP," +
                "FOREIGN KEY (creator_id) REFERENCES students(id) ON DELETE SET NULL," +
                "FOREIGN KEY (leader_id) REFERENCES students(id) ON DELETE SET NULL," +
                "FOREIGN KEY (leader_student_id) REFERENCES students(id) ON DELETE SET NULL," +
                "FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE" +
                ")");

        db.execSQL("CREATE TABLE IF NOT EXISTS group_members (" +
                "group_id INTEGER NOT NULL," +
                "student_id INTEGER NOT NULL," +
                "project_id INTEGER," +
                "course_id INTEGER," +
                "role TEXT DEFAULT 'member' CHECK (role IN ('leader','member'))," +
                "role_in_group TEXT NOT NULL DEFAULT 'Member'," +
                "joined_at TEXT DEFAULT CURRENT_TIMESTAMP," +
                "PRIMARY KEY (group_id, student_id)," +
                "FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE," +
                "FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE" +
                ")");

        db.execSQL("CREATE INDEX IF NOT EXISTS idx_gm_student_course " +
                "ON group_members(student_id, course_id)");

        db.execSQL("CREATE TABLE IF NOT EXISTS tasks (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "project_id INTEGER NOT NULL," +
                "group_id INTEGER," +
                "assigned_student_id INTEGER," +
                "title TEXT NOT NULL," +
                "description TEXT," +
                "priority TEXT NOT NULL DEFAULT 'Medium' CHECK (priority IN ('Low','Medium','High'))," +
                "status TEXT NOT NULL DEFAULT 'Pending' CHECK (status IN ('Pending','In Progress','Completed'))," +
                "due_date TEXT," +
                "FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE," +
                "FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE SET NULL," +
                "FOREIGN KEY (assigned_student_id) REFERENCES students(id) ON DELETE SET NULL" +
                ")");

        db.execSQL("CREATE INDEX IF NOT EXISTS idx_tasks_project " +
                "ON tasks(project_id, id)");

        db.execSQL("CREATE TABLE IF NOT EXISTS task_comments (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "task_id INTEGER NOT NULL," +
                "author_user_id INTEGER," +
                "author_name TEXT NOT NULL," +
                "comment_text TEXT NOT NULL," +
                "created_at TEXT DEFAULT CURRENT_TIMESTAMP," +
                "FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE" +
                ")");

        db.execSQL("CREATE INDEX IF NOT EXISTS idx_task_comments_task " +
                "ON task_comments(task_id, id)");

        db.execSQL("CREATE TABLE IF NOT EXISTS group_messages (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "group_id INTEGER NOT NULL," +
                "sender_user_id INTEGER," +
                "sender_name TEXT NOT NULL," +
                "message_type TEXT NOT NULL DEFAULT 'text' CHECK (message_type IN ('text','system','file'))," +
                "message_text TEXT NOT NULL," +
                "attachment_url TEXT," +
                "created_at TEXT DEFAULT CURRENT_TIMESTAMP," +
                "FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE" +
                ")");

        db.execSQL("CREATE INDEX IF NOT EXISTS idx_group_messages_group " +
                "ON group_messages(group_id, id)");

        db.execSQL("CREATE TABLE IF NOT EXISTS project_files (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "project_id INTEGER NOT NULL," +
                "group_id INTEGER," +
                "uploader_user_id INTEGER," +
                "uploader_name TEXT NOT NULL," +
                "file_name TEXT NOT NULL," +
                "file_type TEXT DEFAULT 'PDF'," +
                "file_size_kb INTEGER DEFAULT 0," +
                "review_status TEXT NOT NULL DEFAULT 'Pending Review' CHECK (review_status IN ('Pending Review','Approved','Needs Revision'))," +
                "uploaded_at TEXT DEFAULT CURRENT_TIMESTAMP," +
                "FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE," +
                "FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE SET NULL" +
                ")");

        db.execSQL("CREATE INDEX IF NOT EXISTS idx_files_project_group " +
                "ON project_files(project_id, group_id)");

        db.execSQL("CREATE TABLE IF NOT EXISTS files (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "project_id INTEGER NOT NULL," +
                "group_id INTEGER," +
                "task_id INTEGER," +
                "uploader_user_id INTEGER," +
                "uploader_name TEXT NOT NULL," +
                "file_name TEXT NOT NULL," +
                "file_path TEXT NOT NULL," +
                "file_type TEXT DEFAULT 'PDF'," +
                "file_size_kb INTEGER DEFAULT 0," +
                "version_label TEXT DEFAULT 'v1.0'," +
                "review_status TEXT NOT NULL DEFAULT 'Pending Review' CHECK (review_status IN ('Pending Review','Approved','Needs Revision'))," +
                "uploaded_at TEXT DEFAULT CURRENT_TIMESTAMP," +
                "FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE," +
                "FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE SET NULL," +
                "FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE SET NULL," +
                "FOREIGN KEY (uploader_user_id) REFERENCES users(id) ON DELETE SET NULL" +
                ")");

        db.execSQL("CREATE INDEX IF NOT EXISTS idx_files_project_group_task " +
                "ON files(project_id, group_id, task_id)");

        db.execSQL("CREATE TABLE IF NOT EXISTS project_milestones (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "project_id INTEGER NOT NULL," +
                "group_id INTEGER," +
                "title TEXT NOT NULL," +
                "description TEXT," +
                "due_date TEXT," +
                "completion_pct INTEGER NOT NULL DEFAULT 0," +
                "status TEXT NOT NULL DEFAULT 'Pending' CHECK (status IN ('Pending','In Progress','Completed','Overdue'))," +
                "sort_order INTEGER NOT NULL DEFAULT 1," +
                "FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE," +
                "FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE SET NULL" +
                ")");

        db.execSQL("CREATE INDEX IF NOT EXISTS idx_pm_project_group_order " +
                "ON project_milestones(project_id, group_id, sort_order)");

        db.execSQL("CREATE TABLE IF NOT EXISTS notifications (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "user_id INTEGER NOT NULL," +
                "title TEXT NOT NULL," +
                "body TEXT NOT NULL," +
                "target_type TEXT NOT NULL DEFAULT 'system' CHECK (target_type IN ('task','chat','group','file','system'))," +
                "target_id INTEGER," +
                "is_read INTEGER NOT NULL DEFAULT 0," +
                "created_at TEXT DEFAULT CURRENT_TIMESTAMP," +
                "FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE" +
                ")");

        db.execSQL("CREATE INDEX IF NOT EXISTS idx_notif_user_read " +
                "ON notifications(user_id, is_read)");

        // SQLite 觸發器：校驗學生班別與專案跨班設定，並自動帶入 project_id、course_id 與 role_in_group
        db.execSQL("CREATE TRIGGER IF NOT EXISTS trg_group_members_validate_insert " +
                "BEFORE INSERT ON group_members " +
                "FOR EACH ROW " +
                "BEGIN " +
                "  SELECT CASE " +
                "    WHEN (SELECT g.project_id FROM groups g WHERE g.id = NEW.group_id) IS NULL " +
                "      OR (SELECT s.class_id FROM students s WHERE s.id = NEW.student_id) IS NULL " +
                "      THEN RAISE(ABORT, 'Invalid student or project group') " +
                "    WHEN (SELECT p.allow_cross_class FROM groups g INNER JOIN projects p ON p.id = g.project_id WHERE g.id = NEW.group_id) = 0 " +
                "      AND (SELECT p.class_id FROM groups g INNER JOIN projects p ON p.id = g.project_id WHERE g.id = NEW.group_id) <> (SELECT s.class_id FROM students s WHERE s.id = NEW.student_id) " +
                "      THEN RAISE(ABORT, 'Student is not in the project class') " +
                "  END; " +
                "END");

        db.execSQL("CREATE TRIGGER IF NOT EXISTS trg_group_members_after_insert " +
                "AFTER INSERT ON group_members " +
                "FOR EACH ROW " +
                "BEGIN " +
                "  UPDATE group_members " +
                "  SET project_id = (SELECT project_id FROM groups WHERE id = NEW.group_id), " +
                "      course_id = (SELECT course_id FROM groups WHERE id = NEW.group_id), " +
                "      role_in_group = CASE WHEN NEW.role = 'leader' THEN 'Leader' ELSE COALESCE(NULLIF(NEW.role_in_group, ''), 'Member') END " +
                "  WHERE group_id = NEW.group_id AND student_id = NEW.student_id; " +
                "END");

        seedMetaData(db);
    }

    @Override
    public void onUpgrade(SQLiteDatabase db, int oldVersion, int newVersion) {
        db.execSQL("DROP TABLE IF EXISTS notifications");
        db.execSQL("DROP TABLE IF EXISTS project_milestones");
        db.execSQL("DROP TABLE IF EXISTS files");
        db.execSQL("DROP TABLE IF EXISTS project_files");
        db.execSQL("DROP TABLE IF EXISTS group_messages");
        db.execSQL("DROP TABLE IF EXISTS chat_messages");
        db.execSQL("DROP TABLE IF EXISTS task_comments");
        db.execSQL("DROP TABLE IF EXISTS tasks");
        db.execSQL("DROP TABLE IF EXISTS group_members");
        db.execSQL("DROP TABLE IF EXISTS groups");
        db.execSQL("DROP TABLE IF EXISTS projects");
        db.execSQL("DROP TABLE IF EXISTS students");
        db.execSQL("DROP TABLE IF EXISTS classes");
        db.execSQL("DROP TABLE IF EXISTS courses");
        db.execSQL("DROP TABLE IF EXISTS teachers");
        db.execSQL("DROP TABLE IF EXISTS users");
        onCreate(db);
    }

    private void seedMetaData(SQLiteDatabase db) {
        db.execSQL("INSERT OR IGNORE INTO users (id, username, email, password_hash, role, two_fa_enabled) VALUES " +
                "(0, 'Root Admin', 'root@teambox.local', '12345', 'admin', 0), " +
                "(1, 'Esther Yuen', 'wyyuen@vtc.edu.hk', '12345', 'teacher', 1), " +
                "(6, 'CHAN Ho Yin', '260222111@stu.vtc.edu.hk', '12345', 'student', 1), " +
                "(7, 'CHUI Ka Chun', '260222112@stu.vtc.edu.hk', '12345', 'student', 1), " +
                "(8, 'LAI Ka-Yu Savio', '260222113@stu.vtc.edu.hk', '12345', 'student', 1), " +
                "(9, 'MIAO Tung', '260222114@stu.vtc.edu.hk', '12345', 'student', 1), " +
                "(10, 'Empty Student', '260222999@stu.vtc.edu.hk', '12345', 'student', 0)");

        db.execSQL("INSERT OR IGNORE INTO teachers (id, user_id, teacher_code, department) VALUES " +
                "(1, 1, 'T48291', 'Information Technology')");

        db.execSQL("INSERT OR IGNORE INTO courses (id, code, name, teacher_id, semester) VALUES " +
                "(1, 'ITE4116M', 'Final Year Project', 1, '2026/27 S1'), " +
                "(2, 'ITE3118', 'Web Application Dev', 1, '2026/27 S1')");

        db.execSQL("INSERT OR IGNORE INTO classes (id, class_code, programme, year_level, section, course_id, teacher_id) VALUES " +
                "(4, 'SE-2B', 'Software Engineering', 2, 'B', 1, 1)");

        db.execSQL("INSERT OR IGNORE INTO students (id, user_id, student_number, major, grade_level, class_id) VALUES " +
                "(1, 6, 'S48291537', 'Software Engineering', 13, 4), " +
                "(2, 7, 'S15942736', 'Software Engineering', 13, 4), " +
                "(3, 8, 'S73658120', 'Software Engineering', 13, 4), " +
                "(4, 9, 'S20473819', 'Software Engineering', 13, 4), " +
                "(5, 10, 'S99999999', 'Software Engineering', 13, 4)");

        db.execSQL("INSERT OR IGNORE INTO projects (id, name, description, course_id, class_id, supervisor_id, status, start_date, end_date, progress, allow_cross_class, default_max_members) VALUES " +
                "(2, 'ITE4116M_SE-2B_Final Year Project', 'Cross-platform Android & PHP academic project collaboration system (TeamBox).', 1, 4, 1, 'Executing', '2026-11-18', '2027-04-30', 45, 0, 4), " +
                "(10, 'ABC', 'Web Application Development group prototype & API integration.', 2, 4, 1, 'Waiting_Send', '2026-11-25', '2026-12-20', 75, 0, 4), " +
                "(11, 'Smart Campus Wayfinder Module', 'Indoor routing & QR checkpoint prototype for SE-2B project showcase.', 1, 4, 1, 'Recruiting', '2026-12-10', '2027-03-31', 15, 0, 4), " +
                "(12, 'DBHelper Transaction Benchmark', 'SQLite & CSV I/W/R/O framework performance evaluation.', 2, 4, 1, 'Completed', '2026-10-01', '2026-11-30', 100, 0, 4)");

        db.execSQL("INSERT OR IGNORE INTO groups (id, project_id, course_id, name, topic, room_type, leader_id, leader_student_id, creator_id, max_members, progress, status, created_at) VALUES " +
                "(5, 2, 1, 'Team 05', 'FYP Main Team Coordination & Sprint Sync', 'team', 1, 1, 1, 4, 55, 'Active', '2026-11-18 10:00:00'), " +
                "(33, 10, 2, 'ABC', 'UI/UX Wireframe & Backend API Discussion', 'chat_room', 2, 2, 2, 4, 75, 'Active', '2026-12-01 11:00:00'), " +
                "(34, 11, 1, 'Wayfinder Squad', 'Recruiting teammates for indoor map & beacon module', 'team', 2, 2, 2, 4, 15, 'Recruiting', '2026-12-10 09:00:00'), " +
                "(35, 12, 2, 'DB Benchmark Pair', 'Completed SQLite & CSV benchmark report', 'team', 2, 2, 2, 4, 100, 'Completed', '2026-10-01 10:00:00'), " +
                "(36, 2, 1, 'Team 06', 'Backup testing group for student_id = 5', 'team', 5, 5, 5, 4, 30, 'Recruiting', '2026-12-12 10:00:00')");

        db.execSQL("INSERT OR IGNORE INTO group_members (group_id, student_id, project_id, course_id, role, role_in_group, joined_at) VALUES " +
                "(5, 1, 2, 1, 'leader', 'Leader', '2026-11-18 10:00:00'), " +
                "(5, 2, 2, 1, 'member', 'Member', '2026-11-18 10:05:00'), " +
                "(5, 3, 2, 1, 'member', 'Member', '2026-11-18 10:10:00'), " +
                "(5, 4, 2, 1, 'member', 'Member', '2026-11-18 10:15:00'), " +
                "(33, 2, 10, 2, 'leader', 'Leader', '2026-12-01 11:00:00'), " +
                "(33, 1, 10, 2, 'member', 'Member', '2026-12-01 11:05:00'), " +
                "(34, 2, 11, 1, 'leader', 'Leader', '2026-12-10 09:00:00'), " +
                "(35, 2, 12, 2, 'leader', 'Leader', '2026-10-01 10:00:00'), " +
                "(36, 5, 2, 1, 'leader', 'Leader', '2026-12-12 10:00:00')");

        db.execSQL("INSERT OR IGNORE INTO tasks (id, project_id, group_id, assigned_student_id, title, description, priority, status, due_date) VALUES " +
                "(1, 2, 5, 2, 'Design TeamBox SQLite & PHP schema', 'Normalize users, students, projects, groups, tasks and chat tables.', 'High', 'Completed', '2026-11-20'), " +
                "(2, 2, 5, 2, 'Implement Login & 2FA VerifyActivity flow', 'Connect login credentials with 6-digit verification code check.', 'High', 'Completed', '2026-11-26'), " +
                "(3, 2, 5, 2, 'Connect StuHomeActivity & StuTasksActivity', 'Bind team progress cards and filterable student task lists.', 'High', 'In Progress', '2026-12-03'), " +
                "(4, 2, 5, 1, 'Review FYP proposal & architecture diagram', 'Check UML class diagram and database ERD consistency.', 'Medium', 'In Progress', '2026-12-05'), " +
                "(5, 2, 5, 3, 'Build group chat & file review UI', 'Complete GroupChactActivity, ChactRoomActivity and NewChatRoomActivity.', 'High', 'In Progress', '2026-12-06'), " +
                "(6, 2, 5, 4, 'Prepare test dataset & UI screenshots', 'Capture screenshots for all student and supervisor flows.', 'Low', 'Pending', '2026-12-09'), " +
                "(7, 2, 5, 2, 'Prepare FYP demo & documentation', 'Finalize interim report and live emulator walkthrough.', 'Medium', 'Pending', '2026-12-12')");

        db.execSQL("INSERT OR IGNORE INTO task_comments (id, task_id, author_user_id, author_name, comment_text, created_at) VALUES " +
                "(1, 1, 6, 'CHAN Ho Yin', 'Schema aligned with MySQL teambox_test.', '2026-11-20 14:30'), " +
                "(2, 1, 7, 'CHUI Ka Chun', 'SQLite foreign keys and triggers verified.', '2026-11-20 15:10'), " +
                "(3, 3, 7, 'CHUI Ka Chun', 'NewChatRoomActivity member selection and status constraint fixed.', '2026-12-07 12:30')");

        db.execSQL("INSERT OR IGNORE INTO group_messages (id, group_id, sender_user_id, sender_name, message_type, message_text, attachment_url, created_at) VALUES " +
                "(1, 5, 6, 'CHAN Ho Yin', 'text', 'Welcome to Team 05 FYP group chat!', NULL, '2026-12-07 09:30'), " +
                "(2, 5, 7, 'CHUI Ka Chun', 'text', 'SQLite tasks & comments sync is ready.', NULL, '2026-12-07 09:35'), " +
                "(3, 5, 8, 'LAI Ka-Yu Savio', 'file', 'Uploaded System_Architecture_v3.pdf for review.', 'files/System_Architecture_v3.pdf', '2026-12-07 10:12'), " +
                "(4, 33, 7, 'CHUI Ka Chun', 'system', 'Topic: UI/UX Wireframe & Backend API Discussion', NULL, '2026-12-07 11:00')");

        db.execSQL("INSERT OR IGNORE INTO project_files (id, project_id, group_id, uploader_user_id, uploader_name, file_name, file_type, file_size_kb, review_status, uploaded_at) VALUES " +
                "(1, 2, 5, 7, 'CHUI Ka Chun', 'TeamBox_ERD_and_Schema_v4.pdf', 'PDF', 842, 'Approved', '2026-11-25 16:20'), " +
                "(2, 2, 5, 8, 'LAI Ka-Yu Savio', 'System_Architecture_v3.pdf', 'PDF', 1240, 'Pending Review', '2026-12-07 10:12')");

        db.execSQL("INSERT OR IGNORE INTO files (id, project_id, group_id, task_id, uploader_user_id, uploader_name, file_name, file_path, file_type, file_size_kb, version_label, review_status, uploaded_at) VALUES " +
                "(1, 2, 5, 1, 7, 'CHUI Ka Chun', 'TeamBox_ERD_and_Schema_v4.pdf', 'files/TeamBox_ERD_and_Schema_v4.pdf', 'PDF', 842, 'v4.0', 'Approved', '2026-11-25 16:20'), " +
                "(2, 2, 5, 4, 8, 'LAI Ka-Yu Savio', 'System_Architecture_v3.pdf', 'files/System_Architecture_v3.pdf', 'PDF', 1240, 'v3.0', 'Pending Review', '2026-12-07 10:12'), " +
                "(3, 2, 5, 5, 7, 'CHUI Ka Chun', 'teambox_alpha_META_v5.sql', 'files/teambox_alpha_META_v5.sql', 'SQL', 64, 'v5.0', 'Approved', '2026-12-07 13:15'), " +
                "(4, 10, 33, NULL, 6, 'CHAN Ho Yin', 'ABC_Wireframe_Flow.png', 'files/ABC_Wireframe_Flow.png', 'PNG', 518, 'v1.2', 'Needs Revision', '2026-12-07 14:05')");

        db.execSQL("INSERT OR IGNORE INTO project_milestones (id, project_id, group_id, title, description, due_date, completion_pct, status, sort_order) VALUES " +
                "(1, 2, 5, 'M1: Proposal & ERD / Schema Design', 'Complete FYP proposal, UML diagrams, MySQL schema and SQLite helper.', '2026-11-20', 100, 'Completed', 1), " +
                "(2, 2, 5, 'M2: Auth, Home Dashboard & Task Module', 'Deliver LoginActivity, 2FA VerifyActivity, StuHomeActivity and StuTasksActivity.', '2026-12-03', 80, 'In Progress', 2), " +
                "(3, 2, 5, 'M3: Group Chat, Files & Milestones Integration', 'Complete GroupChactActivity, ChactRoomActivity, StuFilesActivity and StuMilestonesActivity.', '2026-12-09', 45, 'In Progress', 3), " +
                "(4, 2, 5, 'M4: Interim Report & Demo Walkthrough', 'Finalize interim report, test dataset and live Android walkthrough.', '2026-12-15', 0, 'Pending', 4), " +
                "(5, 10, 33, 'M1: Prototype & API Wireframe Review', 'Finish wireframe flow and backend API contract for ABC prototype.', '2026-12-10', 75, 'In Progress', 1)");

        db.execSQL("INSERT OR IGNORE INTO notifications (id, user_id, title, body, target_type, target_id, is_read, created_at) VALUES " +
                "(1, 1, 'Pending File Review', 'LAI Ka-Yu Savio uploaded System_Architecture_v3.pdf for review.', 'file', 2, 0, '2026-12-07 10:15'), " +
                "(2, 1, 'Team Recruiting Update', 'Team 06 is recruiting additional members under FYP.', 'group', 36, 0, '2026-12-07 11:30'), " +
                "(3, 7, 'New File Uploaded', 'LAI Ka-Yu Savio uploaded System_Architecture_v3.pdf in Team 05.', 'file', 2, 0, '2026-12-07 10:12'), " +
                "(4, 7, 'Task Due Soon', 'Connect StuHomeActivity & StuTasksActivity is In Progress.', 'task', 3, 0, '2026-12-07 09:00')");
    }

    public boolean verifyUserLogin(String uidOrEmail, String password) {
        SQLiteDatabase db = getReadableDatabase();
        String sql = "SELECT id FROM users WHERE (email = ? COLLATE NOCASE OR username = ? COLLATE NOCASE OR CAST(id AS TEXT) = ?) AND password_hash = ? LIMIT 1";
        try (Cursor cursor = db.rawQuery(sql, new String[]{uidOrEmail, uidOrEmail, uidOrEmail, password})) {
            return cursor.moveToFirst();
        }
    }

    public long insertProject(String name, String description, Integer courseId, Integer classId, int supervisorId, String status, String startDate, String endDate, int progress) {
        SQLiteDatabase db = getWritableDatabase();
        ContentValues values = new ContentValues();
        values.put("name", name);
        if (description != null) {
            values.put("description", description);
        }
        if (courseId != null && courseId > 0) {
            values.put("course_id", courseId);
        }
        if (classId != null && classId > 0) {
            values.put("class_id", classId);
        }
        values.put("supervisor_id", supervisorId);
        values.put("status", status != null ? status : "Recruiting");
        if (startDate != null) {
            values.put("start_date", startDate);
        }
        if (endDate != null) {
            values.put("end_date", endDate);
        }
        values.put("progress", Math.max(0, Math.min(100, progress)));
        return db.insert("projects", null, values);
    }

    public long insertGroup(int projectId, Integer courseId, String name, String topic, String roomType, Integer leaderId, Integer creatorId, int maxMembers, String status) {
        return insertGroup(projectId, courseId, name, topic, roomType, leaderId, creatorId, maxMembers, 0, status);
    }

    public long insertGroup(int projectId, Integer courseId, String name, String topic, String roomType, Integer leaderId, Integer creatorId, int maxMembers, int progress, String status) {
        SQLiteDatabase db = getWritableDatabase();
        ContentValues values = new ContentValues();
        values.put("project_id", projectId);
        if (courseId != null && courseId > 0) {
            values.put("course_id", courseId);
        }
        values.put("name", name);
        if (topic != null) {
            values.put("topic", topic);
        }
        values.put("room_type", roomType != null ? roomType : "team");
        if (leaderId != null && leaderId > 0) {
            values.put("leader_id", leaderId);
            values.put("leader_student_id", leaderId);
        }
        if (creatorId != null && creatorId > 0) {
            values.put("creator_id", creatorId);
        }
        values.put("max_members", maxMembers > 0 ? maxMembers : 4);
        values.put("progress", Math.max(0, Math.min(100, progress)));
        values.put("status", status != null ? status : "Executing");
        return db.insert("groups", null, values);
    }

    public long insertGroupMember(int groupId, int studentId, String role) {
        SQLiteDatabase db = getWritableDatabase();
        ContentValues values = new ContentValues();
        values.put("group_id", groupId);
        values.put("student_id", studentId);
        values.put("role", role);
        values.put("role_in_group", "leader".equalsIgnoreCase(role) ? "Leader" : "Member");
        return db.insertOrThrow("group_members", null, values);
    }

    public long insertTask(int projectId, Integer groupId, Integer assignedStudentId, String title, String status, String dueDate) {
        return insertTask(projectId, groupId, assignedStudentId, title, null, "Medium", status, dueDate);
    }

    public long insertTask(int projectId, Integer groupId, Integer assignedStudentId, String title, String description, String priority, String status, String dueDate) {
        SQLiteDatabase db = getWritableDatabase();
        ContentValues values = new ContentValues();
        values.put("project_id", projectId);
        if (groupId != null && groupId >= 0) {
            values.put("group_id", groupId);
        }
        if (assignedStudentId != null && assignedStudentId >= 0) {
            values.put("assigned_student_id", assignedStudentId);
        }
        values.put("title", title);
        if (description != null) {
            values.put("description", description);
        }
        values.put("priority", priority != null ? priority : "Medium");
        values.put("status", status);
        values.put("due_date", dueDate);
        return db.insert("tasks", null, values);
    }

    public int updateTaskStatus(int taskId, String status) {
        SQLiteDatabase db = getWritableDatabase();
        ContentValues values = new ContentValues();
        values.put("status", status);
        return db.update("tasks", values, "id = ?", new String[]{String.valueOf(taskId)});
    }

    public long insertTaskComment(int taskId, int authorUserId, String authorName, String commentText, String createdAt) {
        SQLiteDatabase db = getWritableDatabase();
        ContentValues values = new ContentValues();
        values.put("task_id", taskId);
        values.put("author_user_id", authorUserId);
        values.put("author_name", authorName);
        values.put("comment_text", commentText);
        values.put("created_at", createdAt);
        return db.insert("task_comments", null, values);
    }

    public long insertChatMessage(int groupId, int senderUserId, String senderName, String messageText, String createdAt) {
        return insertChatMessage(groupId, senderUserId, senderName, "text", messageText, null, createdAt);
    }

    public long insertChatMessage(int groupId, int senderUserId, String senderName, String messageType, String messageText, String attachmentUrl, String createdAt) {
        SQLiteDatabase db = getWritableDatabase();
        ContentValues values = new ContentValues();
        values.put("group_id", groupId);
        values.put("sender_user_id", senderUserId);
        values.put("sender_name", senderName);
        values.put("message_type", messageType != null ? messageType : "text");
        values.put("message_text", messageText);
        if (attachmentUrl != null) {
            values.put("attachment_url", attachmentUrl);
        }
        values.put("created_at", createdAt);
        return db.insert("group_messages", null, values);
    }

    public long insertProjectFile(int projectId, Integer groupId, int uploaderUserId, String uploaderName, String fileName, String fileType, int fileSizeKb, String reviewStatus, String uploadedAt) {
        SQLiteDatabase db = getWritableDatabase();
        ContentValues values = new ContentValues();
        values.put("project_id", projectId);
        if (groupId != null && groupId >= 0) {
            values.put("group_id", groupId);
        }
        values.put("uploader_user_id", uploaderUserId);
        values.put("uploader_name", uploaderName);
        values.put("file_name", fileName);
        values.put("file_type", fileType != null ? fileType : "PDF");
        values.put("file_size_kb", fileSizeKb);
        values.put("review_status", reviewStatus != null ? reviewStatus : "Pending Review");
        values.put("uploaded_at", uploadedAt);
        return db.insert("project_files", null, values);
    }

    public long insertFile(int projectId, Integer groupId, Integer taskId, int uploaderUserId, String uploaderName, String fileName, String filePath, String fileType, int fileSizeKb, String versionLabel, String reviewStatus, String uploadedAt) {
        SQLiteDatabase db = getWritableDatabase();
        ContentValues values = new ContentValues();
        values.put("project_id", projectId);
        if (groupId != null && groupId >= 0) {
            values.put("group_id", groupId);
        }
        if (taskId != null && taskId >= 0) {
            values.put("task_id", taskId);
        }
        values.put("uploader_user_id", uploaderUserId);
        values.put("uploader_name", uploaderName);
        values.put("file_name", fileName);
        values.put("file_path", filePath);
        values.put("file_type", fileType != null ? fileType : "PDF");
        values.put("file_size_kb", fileSizeKb);
        values.put("version_label", versionLabel != null ? versionLabel : "v1.0");
        values.put("review_status", reviewStatus != null ? reviewStatus : "Pending Review");
        values.put("uploaded_at", uploadedAt);
        return db.insert("files", null, values);
    }

    public long insertMilestone(int projectId, Integer groupId, String title, String description, String dueDate, int completionPct, String status, int sortOrder) {
        SQLiteDatabase db = getWritableDatabase();
        ContentValues values = new ContentValues();
        values.put("project_id", projectId);
        if (groupId != null && groupId >= 0) {
            values.put("group_id", groupId);
        }
        values.put("title", title);
        if (description != null) {
            values.put("description", description);
        }
        values.put("due_date", dueDate);
        values.put("completion_pct", completionPct);
        values.put("status", status != null ? status : "Pending");
        values.put("sort_order", sortOrder);
        return db.insert("project_milestones", null, values);
    }

    public int getUnreadNotificationCount(int userId) {
        SQLiteDatabase db = getReadableDatabase();
        try (Cursor cursor = db.rawQuery(
                "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0",
                new String[]{String.valueOf(userId)}
        )) {
            if (cursor.moveToFirst()) {
                return cursor.getInt(0);
            }
        }
        return 0;
    }

    public int markNotificationAsRead(int notificationId) {
        SQLiteDatabase db = getWritableDatabase();
        ContentValues values = new ContentValues();
        values.put("is_read", 1);
        return db.update("notifications", values, "id = ?", new String[]{String.valueOf(notificationId)});
    }
}
