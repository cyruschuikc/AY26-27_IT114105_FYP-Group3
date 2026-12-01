package com.example.teambox_alpha;

import android.content.ContentValues;
import android.content.Context;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.database.sqlite.SQLiteOpenHelper;

public class TeamBoxMetaDBhelper extends SQLiteOpenHelper {

    public static final String DATABASE_NAME = "teambox_alpha_META.db";
    public static final int DATABASE_VERSION = 5;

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
                "role TEXT NOT NULL CHECK (role IN ('teacher','student','admin'))" +
                ")");

        db.execSQL("CREATE TABLE IF NOT EXISTS teachers (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "user_id INTEGER NOT NULL UNIQUE," +
                "teacher_code TEXT NOT NULL UNIQUE," +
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
                "course_id INTEGER," +
                "class_id INTEGER," +
                "supervisor_id INTEGER NOT NULL," +
                "status TEXT DEFAULT 'Recruiting' CHECK (status IN ('Recruiting','Waiting_Send','Voting','Executing','Completed','Archived'))," +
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
                "leader_id INTEGER," +
                "creator_id INTEGER," +
                "max_members INTEGER DEFAULT 4," +
                "status TEXT DEFAULT 'Recruiting' CHECK (status IN ('Recruiting','Waiting_Send','Voting','Executing','Completed'))," +
                "FOREIGN KEY (creator_id) REFERENCES students(id) ON DELETE SET NULL," +
                "FOREIGN KEY (leader_id) REFERENCES students(id) ON DELETE SET NULL," +
                "FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE" +
                ")");

        db.execSQL("CREATE TABLE IF NOT EXISTS group_members (" +
                "group_id INTEGER NOT NULL," +
                "student_id INTEGER NOT NULL," +
                "project_id INTEGER," +
                "course_id INTEGER," +
                "role TEXT DEFAULT 'member' CHECK (role IN ('leader','member'))," +
                "joined_at TEXT DEFAULT CURRENT_TIMESTAMP," +
                "PRIMARY KEY (group_id, student_id)," +
                "FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE," +
                "FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE" +
                ")");

        db.execSQL("CREATE TABLE IF NOT EXISTS tasks (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "project_id INTEGER NOT NULL," +
                "group_id INTEGER," +
                "assigned_student_id INTEGER," +
                "title TEXT NOT NULL," +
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

        db.execSQL("CREATE TABLE IF NOT EXISTS chat_messages (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "group_id INTEGER NOT NULL," +
                "sender_user_id INTEGER," +
                "sender_name TEXT NOT NULL," +
                "content TEXT NOT NULL," +
                "created_at TEXT DEFAULT CURRENT_TIMESTAMP," +
                "FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE" +
                ")");

        db.execSQL("CREATE INDEX IF NOT EXISTS idx_chat_messages_group " +
                "ON chat_messages(group_id, id)");

        db.execSQL("CREATE UNIQUE INDEX IF NOT EXISTS uq_group_member_course " +
                "ON group_members(student_id, course_id)");

        // SQLite 觸發器：校驗學生班別與專案跨班設定，並自動帶入 project_id 與 course_id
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
                "      course_id = (SELECT course_id FROM groups WHERE id = NEW.group_id) " +
                "  WHERE group_id = NEW.group_id AND student_id = NEW.student_id; " +
                "END");

        seedMetaData(db);
    }

    @Override
    public void onUpgrade(SQLiteDatabase db, int oldVersion, int newVersion) {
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
        db.execSQL("INSERT OR IGNORE INTO users (id, username, email, password_hash, role) VALUES " +
                "(0, 'Root Admin', 'root@teambox.local', '12345', 'admin'), " +
                "(1, 'Esther Yuen', 'wyyuen@vtc.edu.hk', '12345', 'teacher'), " +
                "(6, 'CHAN Ho Yin', '260222111@stu.vtc.edu.hk', '12345', 'student'), " +
                "(7, 'CHUI Ka Chun', '260222112@stu.vtc.edu.hk', '12345', 'student'), " +
                "(8, 'LAI Ka-Yu Savio', '260222113@stu.vtc.edu.hk', '12345', 'student'), " +
                "(9, 'MIAO Tung', '260222114@stu.vtc.edu.hk', '12345', 'student'), " +
                "(10, 'Empty Student', '260222999@stu.vtc.edu.hk', '12345', 'student')");

        db.execSQL("INSERT OR IGNORE INTO teachers (id, user_id, teacher_code) VALUES " +
                "(1, 1, 'T48291')");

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

        db.execSQL("INSERT OR IGNORE INTO projects (id, name, course_id, class_id, supervisor_id, status, progress, allow_cross_class, default_max_members) VALUES " +
                "(2, 'ITE4116M_SE-2B_Final Year Project', 1, 4, 1, 'Executing', 45, 0, 4), " +
                "(10, 'ABC', 1, 4, 1, 'Waiting_Send', 75, 0, 4)");

        db.execSQL("INSERT OR IGNORE INTO groups (id, project_id, course_id, name, leader_id, creator_id, max_members, status) VALUES " +
                "(5, 2, 1, 'Team 05', 1, 1, 4, 'Executing'), " +
                "(33, 10, 1, 'ABC', 1, 1, 4, 'Executing')");

        db.execSQL("INSERT OR IGNORE INTO group_members (group_id, student_id, project_id, course_id, role) VALUES " +
                "(5, 1, 2, 1, 'leader'), " +
                "(5, 2, 2, 1, 'member'), " +
                "(5, 3, 2, 1, 'member'), " +
                "(5, 4, 2, 1, 'member')");

        db.execSQL("INSERT OR IGNORE INTO tasks (id, project_id, group_id, assigned_student_id, title, status, due_date) VALUES " +
                "(1, 2, 5, 2, 'Design TeamBox SQLite & PHP schema', 'Completed', '2026-11-20'), " +
                "(2, 2, 5, 2, 'Implement Login & 2FA VerifyActivity flow', 'Completed', '2026-11-26'), " +
                "(3, 2, 5, 2, 'Connect StuHomeActivity & StuTasksActivity', 'In Progress', '2026-12-03'), " +
                "(4, 2, 5, 1, 'Review FYP proposal & architecture diagram', 'In Progress', '2026-12-05'), " +
                "(5, 2, 5, 3, 'Build group chat & file review UI', 'In Progress', '2026-12-06'), " +
                "(6, 2, 5, 4, 'Prepare test dataset & UI screenshots', 'Pending', '2026-12-09'), " +
                "(7, 2, 5, 2, 'Prepare FYP demo & documentation', 'Pending', '2026-12-12')");

        db.execSQL("INSERT OR IGNORE INTO task_comments (id, task_id, author_user_id, author_name, comment_text, created_at) VALUES " +
                "(1, 1, 6, 'CHAN Ho Yin', 'Schema aligned with MySQL teambox_test.', '2026-11-20 14:30'), " +
                "(2, 1, 7, 'CHUI Ka Chun', 'SQLite foreign keys and triggers verified.', '2026-11-20 15:10')");

        db.execSQL("INSERT OR IGNORE INTO chat_messages (id, group_id, sender_user_id, sender_name, content, created_at) VALUES " +
                "(1, 5, 6, 'CHAN Ho Yin', 'Welcome to Team 05 FYP group chat!', '09:30'), " +
                "(2, 5, 7, 'CHUI Ka Chun', 'SQLite tasks & comments sync is ready.', '09:35')");
    }

    public boolean verifyUserLogin(String uidOrEmail, String password) {
        SQLiteDatabase db = getReadableDatabase();
        String sql = "SELECT id FROM users WHERE (email = ? COLLATE NOCASE OR username = ? COLLATE NOCASE OR CAST(id AS TEXT) = ?) AND password_hash = ? LIMIT 1";
        try (Cursor cursor = db.rawQuery(sql, new String[]{uidOrEmail, uidOrEmail, uidOrEmail, password})) {
            return cursor.moveToFirst();
        }
    }

    public long insertGroupMember(int groupId, int studentId, String role) {
        SQLiteDatabase db = getWritableDatabase();
        ContentValues values = new ContentValues();
        values.put("group_id", groupId);
        values.put("student_id", studentId);
        values.put("role", role);
        return db.insertOrThrow("group_members", null, values);
    }

    public long insertTask(int projectId, Integer groupId, Integer assignedStudentId, String title, String status, String dueDate) {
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

    public long insertChatMessage(int groupId, int senderUserId, String senderName, String content, String createdAt) {
        SQLiteDatabase db = getWritableDatabase();
        ContentValues values = new ContentValues();
        values.put("group_id", groupId);
        values.put("sender_user_id", senderUserId);
        values.put("sender_name", senderName);
        values.put("content", content);
        values.put("created_at", createdAt);
        return db.insert("chat_messages", null, values);
    }
}
