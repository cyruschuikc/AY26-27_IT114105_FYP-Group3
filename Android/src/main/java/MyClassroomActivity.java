package com.example.teambox_alpha;

import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.database.sqlite.SQLiteOpenHelper;
import android.os.Bundle;
import android.text.Editable;
import android.text.TextWatcher;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.EditText;
import android.widget.ImageButton;
import android.widget.TextView;
import android.widget.Toast;

import androidx.annotation.NonNull;
import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import com.google.android.material.card.MaterialCardView;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.HashSet;
import java.util.List;
import java.util.Locale;
import java.util.Set;

public class MyClassroomActivity extends AppCompatActivity {

    public static final String EXTRA_COURSE_ID = "extra_course_id";
    public static final String EXTRA_COURSE_CODE = "extra_course_code";
    public static final String EXTRA_COURSE_NAME = "extra_course_name";
    public static final String EXTRA_CLASS_NAME = "extra_class_name";

    private RecyclerView rvCourses;
    private EditText etSearchCourse;
    private TextView tvEmptyState;
    private TextView tvClassroomSummary;

    private CourseAdapter adapter;
    private final List<CourseItem> allCourses = new ArrayList<>();

    private String currentUserId = "";
    private String currentRole = "student";

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_my_classroom);

        loadSession();
        bindViews();
        setupRecyclerView();
        setupSearch();
        loadClassrooms();
    }

    @Override
    protected void onResume() {
        super.onResume();
        loadClassrooms();
    }

    private void loadSession() {
        SharedPreferences prefs = getSharedPreferences("TeamBoxSession", MODE_PRIVATE);
        currentUserId = firstNonEmpty(
                prefs.getString("user_id", ""),
                prefs.getString("student_id", ""),
                prefs.getString("teacher_id", ""),
                getIntent().getStringExtra("user_id")
        );
        currentRole = firstNonEmpty(
                prefs.getString("role", ""),
                getIntent().getStringExtra("role"),
                "student"
        ).toLowerCase(Locale.ROOT);
    }

    private void bindViews() {
        ImageButton btnBack = findViewById(R.id.btnBack);
        if (btnBack != null) {
            btnBack.setOnClickListener(v -> finish());
        }

        tvClassroomSummary = findViewById(R.id.tvClassroomSummary);
        etSearchCourse = findViewById(R.id.etSearchCourse);
        tvEmptyState = findViewById(R.id.tvEmptyState);
        rvCourses = findViewById(R.id.rvCourses);
    }

    private void setupRecyclerView() {
        rvCourses.setLayoutManager(new LinearLayoutManager(this));
        adapter = new CourseAdapter(new ArrayList<>(), this::onCourseClicked);
        rvCourses.setAdapter(adapter);
    }

    private void setupSearch() {
        if (etSearchCourse == null) return;
        etSearchCourse.addTextChangedListener(new TextWatcher() {
            @Override
            public void beforeTextChanged(CharSequence s, int start, int count, int after) { }

            @Override
            public void onTextChanged(CharSequence s, int start, int before, int count) {
                filterCourses(s != null ? s.toString() : "");
            }

            @Override
            public void afterTextChanged(Editable s) { }
        });
    }

    private void loadClassrooms() {
        allCourses.clear();

        SQLiteOpenHelper helper = resolveDatabaseHelper();
        if (helper != null) {
            try {
                SQLiteDatabase db = helper.getReadableDatabase();
                queryCoursesFromDb(db);
            } catch (Exception e) {
                Toast.makeText(this, "無法讀取課程資料：" + e.getMessage(), Toast.LENGTH_SHORT).show();
            }
        }

        if (allCourses.isEmpty()) {
            // 若本機尚未同步 courses 表，先顯示安全空狀態；需要本地演示可改為呼叫 seedFallbackCourses()
            updateSummaryAndEmptyState(0);
            adapter.submitList(new ArrayList<>());
            return;
        }

        filterCourses(etSearchCourse != null ? etSearchCourse.getText().toString() : "");
    }

    /**
     * 依專案內現有 SQLiteOpenHelper 名稱調整；若無，可改為直接 new SQLiteDatabase 路徑開啟。
     */
    private SQLiteOpenHelper resolveDatabaseHelper() {
        try {
            Class<?> helperClass = Class.forName("com.example.teambox_alpha.DatabaseHelper");
            java.lang.reflect.Constructor<?> ctor = helperClass.getConstructor(android.content.Context.class);
            return (SQLiteOpenHelper) ctor.newInstance(this);
        } catch (Exception ignored) {
            return null;
        }
    }

    private void queryCoursesFromDb(SQLiteDatabase db) {
        if (!tableExists(db, "courses")) {
            return;
        }

        Set<String> courseCols = getColumns(db, "courses");
        String idCol = pickColumn(courseCols, "course_id", "id");
        String codeCol = pickColumn(courseCols, "course_code", "code");
        String nameCol = pickColumn(courseCols, "course_name", "name", "title");
        String termCol = pickColumn(courseCols, "term", "semester", "academic_year");
        String classIdCol = pickColumn(courseCols, "class_id");
        String teacherIdCol = pickColumn(courseCols, "teacher_id", "instructor_id");

        StringBuilder sql = new StringBuilder("SELECT ");
        sql.append(idCol != null ? "c." + idCol + " AS cid" : "'' AS cid");
        sql.append(", ").append(codeCol != null ? "c." + codeCol + " AS ccode" : "'' AS ccode");
        sql.append(", ").append(nameCol != null ? "c." + nameCol + " AS cname" : "'Untitled Course' AS cname");
        sql.append(", ").append(termCol != null ? "c." + termCol + " AS cterm" : "'' AS cterm");

        boolean hasClasses = tableExists(db, "classes") && classIdCol != null;
        Set<String> classCols = hasClasses ? getColumns(db, "classes") : new HashSet<>();
        String classNameCol = pickColumn(classCols, "class_name", "name", "code");
        String classKeyCol = pickColumn(classCols, "class_id", "id");
        if (hasClasses && classKeyCol != null && classNameCol != null) {
            sql.append(", cl.").append(classNameCol).append(" AS clname");
        } else {
            sql.append(", '' AS clname");
        }

        boolean hasTeachers = tableExists(db, "teachers") && teacherIdCol != null;
        Set<String> teacherCols = hasTeachers ? getColumns(db, "teachers") : new HashSet<>();
        String teacherNameCol = pickColumn(teacherCols, "teacher_name", "name", "full_name");
        String teacherKeyCol = pickColumn(teacherCols, "teacher_id", "id");
        if (hasTeachers && teacherKeyCol != null && teacherNameCol != null) {
            sql.append(", t.").append(teacherNameCol).append(" AS tname");
        } else {
            sql.append(", '' AS tname");
        }

        sql.append(" FROM courses c");
        if (hasClasses && classKeyCol != null && classNameCol != null) {
            sql.append(" LEFT JOIN classes cl ON c.").append(classIdCol).append(" = cl.").append(classKeyCol);
        }
        if (hasTeachers && teacherKeyCol != null && teacherNameCol != null) {
            sql.append(" LEFT JOIN teachers t ON c.").append(teacherIdCol).append(" = t.").append(teacherKeyCol);
        }

        List<String> args = new ArrayList<>();
        if (!currentUserId.isEmpty()) {
            if ("teacher".equals(currentRole) && teacherIdCol != null) {
                sql.append(" WHERE c.").append(teacherIdCol).append(" = ?");
                args.add(currentUserId);
            } else if (tableExists(db, "enrollments") && idCol != null) {
                Set<String> enrollCols = getColumns(db, "enrollments");
                String enrollCourseCol = pickColumn(enrollCols, "course_id");
                String enrollStudentCol = pickColumn(enrollCols, "student_id", "user_id");
                if (enrollCourseCol != null && enrollStudentCol != null) {
                    sql.append(" WHERE c.").append(idCol).append(" IN (SELECT ").append(enrollCourseCol)
                            .append(" FROM enrollments WHERE ").append(enrollStudentCol).append(" = ?)");
                    args.add(currentUserId);
                }
            }
        }

        if (codeCol != null) {
            sql.append(" ORDER BY c.").append(codeCol).append(" ASC");
        }

        try (Cursor cursor = db.rawQuery(sql.toString(), args.toArray(new String[0]))) {
            while (cursor.moveToNext()) {
                CourseItem item = new CourseItem();
                item.courseId = safeString(cursor, "cid");
                item.courseCode = safeString(cursor, "ccode");
                item.courseName = safeString(cursor, "cname");
                item.term = safeString(cursor, "cterm");
                item.className = safeString(cursor, "clname");
                item.teacherName = safeString(cursor, "tname");
                allCourses.add(item);
            }
        }
    }

    private void filterCourses(String keyword) {
        String q = keyword.trim().toLowerCase(Locale.ROOT);
        List<CourseItem> filtered = new ArrayList<>();
        for (CourseItem item : allCourses) {
            if (q.isEmpty()
                    || item.courseCode.toLowerCase(Locale.ROOT).contains(q)
                    || item.courseName.toLowerCase(Locale.ROOT).contains(q)
                    || item.className.toLowerCase(Locale.ROOT).contains(q)
                    || item.teacherName.toLowerCase(Locale.ROOT).contains(q)) {
                filtered.add(item);
            }
        }
        adapter.submitList(filtered);
        updateSummaryAndEmptyState(filtered.size());
    }

    private void updateSummaryAndEmptyState(int visibleCount) {
        if (tvClassroomSummary != null) {
            String roleLabel = "teacher".equals(currentRole) ? "Teacher" : "Student";
            tvClassroomSummary.setText(String.format(Locale.US, "%s · %d Course(s)", roleLabel, visibleCount));
        }
        if (tvEmptyState != null) {
            tvEmptyState.setVisibility(visibleCount == 0 ? View.VISIBLE : View.GONE);
        }
    }

    private void onCourseClicked(CourseItem item) {
        String[] options = {"Projects", "Files", "Milestones"};
        new AlertDialog.Builder(this)
                .setTitle(item.courseCode.isEmpty() ? item.courseName : item.courseCode + " - " + item.courseName)
                .setItems(options, (dialog, which) -> {
                    Class<?> target;
                    if (which == 0) {
                        target = "teacher".equals(currentRole) ? TeacherProjectsActivity.class : StuProjectsActivity.class;
                    } else if (which == 1) {
                        target = "teacher".equals(currentRole) ? TeacherFilesActivity.class : StuFilesActivity.class;
                    } else {
                        target = "teacher".equals(currentRole) ? TeacherMilestonesActivity.class : StuMilestonesActivity.class;
                    }

                    Intent intent = new Intent(this, target);
                    intent.putExtra(EXTRA_COURSE_ID, item.courseId);
                    intent.putExtra(EXTRA_COURSE_CODE, item.courseCode);
                    intent.putExtra(EXTRA_COURSE_NAME, item.courseName);
                    intent.putExtra(EXTRA_CLASS_NAME, item.className);
                    startActivity(intent);
                })
                .show();
    }

    private boolean tableExists(SQLiteDatabase db, String table) {
        try (Cursor c = db.rawQuery(
                "SELECT name FROM sqlite_master WHERE type='table' AND name=?",
                new String[]{table})) {
            return c.moveToFirst();
        }
    }

    private Set<String> getColumns(SQLiteDatabase db, String table) {
        Set<String> cols = new HashSet<>();
        try (Cursor c = db.rawQuery("PRAGMA table_info(" + table + ")", null)) {
            int nameIdx = c.getColumnIndex("name");
            if (nameIdx >= 0) {
                while (c.moveToNext()) {
                    cols.add(c.getString(nameIdx).toLowerCase(Locale.ROOT));
                }
            }
        }
        return cols;
    }

    private String pickColumn(Set<String> cols, String... candidates) {
        for (String candidate : candidates) {
            if (cols.contains(candidate.toLowerCase(Locale.ROOT))) {
                return candidate;
            }
        }
        return null;
    }

    private String safeString(Cursor cursor, String colName) {
        int idx = cursor.getColumnIndex(colName);
        return idx >= 0 && !cursor.isNull(idx) ? cursor.getString(idx).trim() : "";
    }

    private String firstNonEmpty(String... values) {
        for (String v : values) {
            if (v != null && !v.trim().isEmpty()) {
                return v.trim();
            }
        }
        return "";
    }

    // ---------------- Model ----------------
    private static class CourseItem {
        String courseId = "";
        String courseCode = "";
        String courseName = "";
        String term = "";
        String className = "";
        String teacherName = "";
    }

    // ---------------- Adapter ----------------
    private static class CourseAdapter extends RecyclerView.Adapter<CourseAdapter.CourseViewHolder> {

        interface OnCourseClickListener {
            void onClick(CourseItem item);
        }

        private List<CourseItem> items;
        private final OnCourseClickListener listener;

        CourseAdapter(List<CourseItem> items, OnCourseClickListener listener) {
            this.items = items;
            this.listener = listener;
        }

        void submitList(List<CourseItem> nextItems) {
            this.items = nextItems;
            notifyDataSetChanged();
        }

        @NonNull
        @Override
        public CourseViewHolder onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            View view = LayoutInflater.from(parent.getContext())
                    .inflate(R.layout.item_my_classroom_course, parent, false);
            return new CourseViewHolder(view);
        }

        @Override
        public void onBindViewHolder(@NonNull CourseViewHolder holder, int position) {
            CourseItem item = items.get(position);
            holder.tvCode.setText(item.courseCode.isEmpty() ? "COURSE" : item.courseCode);
            holder.tvName.setText(item.courseName.isEmpty() ? "Untitled Course" : item.courseName);

            List<String> meta = new ArrayList<>();
            if (!item.className.isEmpty()) meta.add("Class: " + item.className);
            if (!item.term.isEmpty()) meta.add("Term: " + item.term);
            holder.tvMeta.setText(meta.isEmpty() ? "General Classroom" : String.join(" · ", meta));

            holder.tvTeacher.setText(item.teacherName.isEmpty() ? "Instructor: TBA" : "Instructor: " + item.teacherName);
            holder.card.setOnClickListener(v -> listener.onClick(item));
        }

        @Override
        public int getItemCount() {
            return items.size();
        }

        static class CourseViewHolder extends RecyclerView.ViewHolder {
            final MaterialCardView card;
            final TextView tvCode;
            final TextView tvName;
            final TextView tvMeta;
            final TextView tvTeacher;

            CourseViewHolder(@NonNull View itemView) {
                super(itemView);
                card = itemView.findViewById(R.id.cvCourseItem);
                tvCode = itemView.findViewById(R.id.tvCourseCode);
                tvName = itemView.findViewById(R.id.tvCourseName);
                tvMeta = itemView.findViewById(R.id.tvCourseMeta);
                tvTeacher = itemView.findViewById(R.id.tvCourseTeacher);
            }
        }
    }
}
