package com.example.teambox_alpha;

import android.content.Intent;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.os.Bundle;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.AdapterView;
import android.widget.ArrayAdapter;
import android.widget.ImageButton;
import android.widget.Spinner;
import android.widget.TextView;

import androidx.activity.EdgeToEdge;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import com.google.android.material.floatingactionbutton.FloatingActionButton;

import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;

public class AssessmentActivity extends AppCompatActivity {

    public static final String EXTRA_USER_ROLE = "EXTRA_USER_ROLE";
    public static final String EXTRA_IS_ROOT_MODE = "EXTRA_IS_ROOT_MODE";
    public static final String EXTRA_ROOT_TARGET_PORTAL = "EXTRA_ROOT_TARGET_PORTAL";
    public static final String EXTRA_STUDENT_ID = "EXTRA_STUDENT_ID";

    private TeamBoxMetaDBhelper dbHelper;
    private RecyclerView rvAssessments;
    private TextView tvEmpty;
    private Spinner spFilterProgramme;
    private Spinner spFilterModule;
    private Spinner spFilterClass;
    private Spinner spFilterTeam;

    private boolean isTeacherView = false;
    private int currentStudentId = -1;
    private boolean isInitializingFilters = true;

    private final List<String> programmeValues = new ArrayList<>();
    private final List<Integer> courseIds = new ArrayList<>();
    private final List<Integer> classIds = new ArrayList<>();
    private final List<Integer> groupIds = new ArrayList<>();

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_assessment);

        View flRoot = findViewById(R.id.flAssessmentRoot);
        if (flRoot != null) {
            ViewCompat.setOnApplyWindowInsetsListener(flRoot, (v, insets) -> {
                Insets bars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
                v.setPadding(bars.left, bars.top, bars.right, bars.bottom);
                return insets;
            });
        }
        if (getSupportActionBar() != null) getSupportActionBar().hide();

        ImageButton btBack = findViewById(R.id.btBackAssessment);
        if (btBack != null) btBack.setOnClickListener(v -> finish());

        TextView tvRootModeBadge = findViewById(R.id.tvRootModeBadge);
        FloatingActionButton fabAddAssessment = findViewById(R.id.fabAddAssessment);

        rvAssessments = findViewById(R.id.rvAssessments);
        tvEmpty = findViewById(R.id.tvAssessmentEmpty);
        spFilterProgramme = findViewById(R.id.spFilterProgramme);
        spFilterModule = findViewById(R.id.spFilterModule);
        spFilterClass = findViewById(R.id.spFilterClass);
        spFilterTeam = findViewById(R.id.spFilterTeam);

        rvAssessments.setLayoutManager(new LinearLayoutManager(this));

        Intent intent = getIntent();
        String rawRole = intent.getStringExtra(EXTRA_USER_ROLE);
        boolean isRootMode = intent.getBooleanExtra(EXTRA_IS_ROOT_MODE, false);
        String rootPortal = intent.getStringExtra(EXTRA_ROOT_TARGET_PORTAL);
        currentStudentId = intent.getIntExtra(EXTRA_STUDENT_ID, -1);

        // 1. 判斷實際生效角色（Root Admin 依所選 portal 決定）
        String effectiveRole = (isRootMode && "admin".equalsIgnoreCase(rawRole))
                ? (rootPortal != null ? rootPortal : "teacher")
                : rawRole;
        isTeacherView = "teacher".equalsIgnoreCase(effectiveRole);

        // 2. 控制 UI 權限顯示
        if (tvRootModeBadge != null) {
            tvRootModeBadge.setVisibility(isRootMode ? View.VISIBLE : View.GONE);
        }
        if (fabAddAssessment != null) {
            fabAddAssessment.setVisibility(isTeacherView ? View.VISIBLE : View.GONE);
            fabAddAssessment.setOnClickListener(v -> {
                // TODO: 開啟新增 Assessment Dialog / Activity
            });
        }

        dbHelper = new TeamBoxMetaDBhelper(this);

        setupFilterSpinners();
        reloadAssessments();
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (!isInitializingFilters) {
            reloadAssessments();
        }
    }

    private void setupFilterSpinners() {
        SQLiteDatabase db = dbHelper.getReadableDatabase();

        Map<String, String> programmes = new LinkedHashMap<>();
        programmes.put("ALL", "All Programmes");

        Map<Integer, String> courses = new LinkedHashMap<>();
        courses.put(-1, "All Modules");

        Map<Integer, String> classes = new LinkedHashMap<>();
        classes.put(-1, "All Classes");

        Map<Integer, String> groups = new LinkedHashMap<>();
        groups.put(-1, "All Teams");

        try {
            if (!isTeacherView && currentStudentId > 0) {
                try (Cursor c = db.rawQuery(
                        "SELECT DISTINCT COALESCE(cl.programme, 'General'), c.id, COALESCE(c.code, 'Module'), " +
                                "cl.id, COALESCE(cl.class_code, 'Class') " +
                                "FROM students s " +
                                "LEFT JOIN classes cl ON cl.id = s.class_id " +
                                "LEFT JOIN courses c ON c.id = cl.course_id " +
                                "WHERE s.id = ?",
                        new String[]{String.valueOf(currentStudentId)}
                )) {
                    while (c.moveToNext()) {
                        String prog = c.getString(0);
                        programmes.put(prog, prog);
                        if (!c.isNull(1)) courses.put(c.getInt(1), c.getString(2));
                        if (!c.isNull(3)) classes.put(c.getInt(3), c.getString(4));
                    }
                }
            } else {
                try (Cursor c = db.rawQuery("SELECT DISTINCT COALESCE(programme, 'General') FROM classes ORDER BY programme", null)) {
                    while (c.moveToNext()) {
                        String prog = c.getString(0);
                        programmes.put(prog, prog);
                    }
                }
                try (Cursor c = db.rawQuery("SELECT id, COALESCE(code, name) FROM courses ORDER BY code", null)) {
                    while (c.moveToNext()) {
                        courses.put(c.getInt(0), c.getString(1));
                    }
                }
                try (Cursor c = db.rawQuery("SELECT id, COALESCE(class_code, name) FROM classes ORDER BY class_code", null)) {
                    while (c.moveToNext()) {
                        classes.put(c.getInt(0), c.getString(1));
                    }
                }
            }

            try (Cursor c = db.rawQuery("SELECT id, COALESCE(name, 'Team') FROM groups ORDER BY name", null)) {
                while (c.moveToNext()) {
                    groups.put(c.getInt(0), c.getString(1));
                }
            }
        } catch (Exception ignored) {
        }

        programmeValues.clear();
        programmeValues.addAll(programmes.keySet());
        bindSpinner(spFilterProgramme, new ArrayList<>(programmes.values()));

        courseIds.clear();
        courseIds.addAll(courses.keySet());
        bindSpinner(spFilterModule, new ArrayList<>(courses.values()));

        classIds.clear();
        classIds.addAll(classes.keySet());
        bindSpinner(spFilterClass, new ArrayList<>(classes.values()));

        groupIds.clear();
        groupIds.addAll(groups.keySet());
        bindSpinner(spFilterTeam, new ArrayList<>(groups.values()));

        AdapterView.OnItemSelectedListener filterListener = new AdapterView.OnItemSelectedListener() {
            @Override
            public void onItemSelected(AdapterView<?> parent, View view, int position, long id) {
                if (!isInitializingFilters) {
                    reloadAssessments();
                }
            }

            @Override
            public void onNothingSelected(AdapterView<?> parent) {
            }
        };

        if (spFilterProgramme != null) spFilterProgramme.setOnItemSelectedListener(filterListener);
        if (spFilterModule != null) spFilterModule.setOnItemSelectedListener(filterListener);
        if (spFilterClass != null) spFilterClass.setOnItemSelectedListener(filterListener);
        if (spFilterTeam != null) spFilterTeam.setOnItemSelectedListener(filterListener);

        isInitializingFilters = false;
    }

    private void bindSpinner(Spinner spinner, List<String> labels) {
        if (spinner == null) return;
        ArrayAdapter<String> adapter = new ArrayAdapter<>(
                this,
                android.R.layout.simple_spinner_item,
                labels
        );
        adapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spinner.setAdapter(adapter);
    }

    private void reloadAssessments() {
        List<String> items = new ArrayList<>();
        SQLiteDatabase db = dbHelper.getReadableDatabase();

        // 3. 動態建構 SQL（學生只看所屬 class；老師/Root 可按篩選條件檢視）
        StringBuilder sql = new StringBuilder(
                "SELECT a.id, COALESCE(a.title, 'Assessment'), " +
                        "COALESCE(c.code, ''), COALESCE(cl.class_code, ''), " +
                        "COALESCE(a.due_date, ''), COALESCE(a.is_open, 1), " +
                        "COALESCE(sub.status, 'Pending'), sub.score " +
                        "FROM assessments a " +
                        "LEFT JOIN courses c ON c.id = a.course_id " +
                        "LEFT JOIN classes cl ON cl.id = a.class_id " +
                        "LEFT JOIN assessment_submissions sub " +
                        "  ON sub.assessment_id = a.id " +
                        (currentStudentId > 0 ? "AND sub.student_id = " + currentStudentId + " " : "AND 0 = 1 ") +
                        "WHERE 1=1 "
        );
        List<String> args = new ArrayList<>();

        if (!isTeacherView && currentStudentId > 0) {
            sql.append("AND a.class_id = (SELECT class_id FROM students WHERE id = ?) ");
            args.add(String.valueOf(currentStudentId));
        }

        String selectedProgramme = getSelectedProgramme();
        if (selectedProgramme != null && !"ALL".equals(selectedProgramme)) {
            sql.append("AND cl.programme = ? ");
            args.add(selectedProgramme);
        }

        int selectedCourseId = getSelectedId(spFilterModule, courseIds);
        if (selectedCourseId > 0) {
            sql.append("AND a.course_id = ? ");
            args.add(String.valueOf(selectedCourseId));
        }

        int selectedClassId = getSelectedId(spFilterClass, classIds);
        if (selectedClassId > 0) {
            sql.append("AND a.class_id = ? ");
            args.add(String.valueOf(selectedClassId));
        }

        int selectedGroupId = getSelectedId(spFilterTeam, groupIds);
        if (selectedGroupId > 0) {
            sql.append("AND a.group_id = ? ");
            args.add(String.valueOf(selectedGroupId));
        }

        sql.append("ORDER BY a.id DESC");

        try (Cursor c = db.rawQuery(sql.toString(), args.toArray(new String[0]))) {
            while (c.moveToNext()) {
                String title = c.getString(1);
                String moduleCode = c.getString(2);
                String classCode = c.getString(3);
                String dueDate = c.getString(4);
                boolean isOpen = c.getInt(5) == 1;
                String status = isTeacherView ? (isOpen ? "OPEN" : "CLOSED") : c.getString(6);

                StringBuilder line = new StringBuilder(title)
                        .append(" · ").append(status);

                if (!moduleCode.isEmpty() || !classCode.isEmpty()) {
                    line.append(" [").append(moduleCode);
                    if (!moduleCode.isEmpty() && !classCode.isEmpty()) line.append("/");
                    line.append(classCode).append("]");
                }

                if (!isTeacherView && !c.isNull(7)) {
                    line.append(String.format(Locale.US, " (%.1f)", c.getDouble(7)));
                } else if (!dueDate.isEmpty()) {
                    line.append(" · Due ").append(dueDate);
                }

                items.add(line.toString());
            }
        } catch (Exception ignored) {
        }

        if (items.isEmpty()) {
            if (tvEmpty != null) tvEmpty.setVisibility(View.VISIBLE);
            rvAssessments.setAdapter(null);
        } else {
            if (tvEmpty != null) tvEmpty.setVisibility(View.GONE);
            rvAssessments.setAdapter(new SimpleListAdapter(items));
        }
    }

    private String getSelectedProgramme() {
        if (spFilterProgramme == null || programmeValues.isEmpty()) return "ALL";
        int pos = spFilterProgramme.getSelectedItemPosition();
        if (pos < 0 || pos >= programmeValues.size()) return "ALL";
        return programmeValues.get(pos);
    }

    private int getSelectedId(Spinner spinner, List<Integer> ids) {
        if (spinner == null || ids.isEmpty()) return -1;
        int pos = spinner.getSelectedItemPosition();
        if (pos < 0 || pos >= ids.size()) return -1;
        return ids.get(pos);
    }

    private static class SimpleListAdapter extends RecyclerView.Adapter<SimpleListAdapter.VH> {
        private final List<String> data;

        SimpleListAdapter(List<String> data) {
            this.data = data;
        }

        @NonNull
        @Override
        public VH onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            View v = LayoutInflater.from(parent.getContext())
                    .inflate(android.R.layout.simple_list_item_1, parent, false);
            return new VH(v);
        }

        @Override
        public void onBindViewHolder(@NonNull VH holder, int position) {
            holder.tv.setText(data.get(position));
        }

        @Override
        public int getItemCount() {
            return data.size();
        }

        static class VH extends RecyclerView.ViewHolder {
            final TextView tv;

            VH(View v) {
                super(v);
                tv = v.findViewById(android.R.id.text1);
            }
        }
    }
}
