package com.example.teambox_alpha;

import android.app.AlertDialog;
import android.content.ContentValues;
import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.graphics.Color;
import android.os.Bundle;
import android.text.Editable;
import android.text.TextUtils;
import android.text.TextWatcher;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.AdapterView;
import android.widget.ArrayAdapter;
import android.widget.BaseAdapter;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ListView;
import android.widget.Spinner;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import com.google.android.material.floatingactionbutton.FloatingActionButton;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.List;
import java.util.Locale;

public class TeacherTasksActivity extends AppCompatActivity {

    private static final String[] TASK_STATUSES = {
            "Pending", "In Progress", "Completed"
    };

    private static final String[] TASK_PRIORITIES = {
            "Low", "Medium", "High"
    };

    private TeamBoxMetaDBhelper metaDbHelper;

    private int currentUserId = -1;
    private int currentTeacherId = -1;
    private int currentTwoFaEnabled = 1;
    private boolean isRootMode = false;
    private String rootTargetPortal = LoginActivity.PORTAL_TEACHER;
    private int selectedProjectId = -1;
    private int projectFilterId = -1;
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private String currentAvatarUrl = "";

    private TextView tvTchTasksScope;
    private TextView tvTchTasksCountBadge;
    private Spinner spTchTasksProjectFilter;
    private EditText etTchSearchTask;
    private Button btnTchTaskFilterAll;
    private Button btnTchTaskFilterPending;
    private Button btnTchTaskFilterInProgress;
    private Button btnTchTaskFilterCompleted;
    private ListView lvTeacherTasks;
    private LinearLayout llTchTasksEmpty;
    private FloatingActionButton fabTchAddTask;

    private String activeStatusFilter = "All";
    private String activeSearchQuery = "";

    private final List<ProjectOption> projectOptions = new ArrayList<>();
    private final List<GroupOption> groupOptions = new ArrayList<>();
    private final List<StudentOption> studentOptions = new ArrayList<>();
    private final List<TeacherTaskRecord> allTasks = new ArrayList<>();
    private final List<TeacherTaskRecord> displayedTasks = new ArrayList<>();
    private TeacherTaskAdapter adapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_teacher_tasks);

        View rootView = findViewById(R.id.flTeacherTaskRoot);
        if (rootView == null) {
            rootView = findViewById(android.R.id.content);
        }
        if (rootView != null) {
            ViewCompat.setOnApplyWindowInsetsListener(rootView, (v, insets) -> {
                Insets systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
                v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom);
                return insets;
            });
        }

        metaDbHelper = new TeamBoxMetaDBhelper(this);
        loadSessionExtras(getIntent());
        resolveTeacherIdIfNeeded();
        initViews();
        setupListeners();
        loadProjectFilterOptions();
        reloadTasksAndList();
    }

    @Override
    protected void onNewIntent(@NonNull Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        loadSessionExtras(intent);
        resolveTeacherIdIfNeeded();
        if (tvTchTasksScope != null) {
            String actor = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
            tvTchTasksScope.setText(actor + (isRootMode ? " [ROOT]" : "") + " · Assignments · Priorities · Deadlines");
        }
        loadProjectFilterOptions();
        reloadTasksAndList();
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (metaDbHelper != null) {
            resolveTeacherIdIfNeeded();
            reloadTasksAndList();
        }
    }

    private void loadSessionExtras(Intent intent) {
        SharedPreferences prefs = getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE);

        currentUserId = intent != null
                ? intent.getIntExtra(LoginActivity.KEY_USER_ID, prefs.getInt(LoginActivity.KEY_USER_ID, -1))
                : prefs.getInt(LoginActivity.KEY_USER_ID, -1);
        currentTeacherId = intent != null
                ? intent.getIntExtra(VerifyActivity.EXTRA_TEACHER_ID, prefs.getInt(VerifyActivity.EXTRA_TEACHER_ID, -1))
                : prefs.getInt(VerifyActivity.EXTRA_TEACHER_ID, -1);
        currentTwoFaEnabled = intent != null
                ? intent.getIntExtra(LoginActivity.KEY_TWO_FA_ENABLED, prefs.getInt(LoginActivity.KEY_TWO_FA_ENABLED, 1))
                : prefs.getInt(LoginActivity.KEY_TWO_FA_ENABLED, 1);
        isRootMode = intent != null
                ? intent.getBooleanExtra(LoginActivity.EXTRA_IS_ROOT_MODE, prefs.getBoolean(LoginActivity.EXTRA_IS_ROOT_MODE, false))
                : prefs.getBoolean(LoginActivity.EXTRA_IS_ROOT_MODE, false);

        String extraPortal = intent != null ? intent.getStringExtra(LoginActivity.EXTRA_ROOT_TARGET_PORTAL) : null;
        rootTargetPortal = !TextUtils.isEmpty(extraPortal)
                ? extraPortal
                : prefs.getString(LoginActivity.KEY_ROOT_TARGET_PORTAL, LoginActivity.PORTAL_TEACHER);

        int prefProjectId = prefs.getInt(StuHomeActivity.EXTRA_PROJECT_ID, -1);
        int intentProjectId = intent != null ? intent.getIntExtra(StuHomeActivity.EXTRA_PROJECT_ID, -1) : -1;
        selectedProjectId = prefProjectId >= 0 ? prefProjectId : intentProjectId;
        projectFilterId = selectedProjectId;

        currentUsername = intent != null ? intent.getStringExtra(LoginActivity.KEY_USER_USERNAME) : null;
        if (TextUtils.isEmpty(currentUsername)) {
            currentUsername = prefs.getString(LoginActivity.KEY_USER_USERNAME, "");
        }
        currentEmail = intent != null ? intent.getStringExtra(LoginActivity.KEY_USER_EMAIL) : null;
        if (TextUtils.isEmpty(currentEmail)) {
            currentEmail = prefs.getString(LoginActivity.KEY_USER_EMAIL, "");
        }
        currentRole = intent != null ? intent.getStringExtra(LoginActivity.KEY_USER_ROLE) : null;
        if (TextUtils.isEmpty(currentRole)) {
            currentRole = prefs.getString(LoginActivity.KEY_USER_ROLE, "");
        }
        currentAvatarUrl = intent != null ? intent.getStringExtra(LoginActivity.KEY_USER_AVATAR_URL) : null;
        if (TextUtils.isEmpty(currentAvatarUrl)) {
            currentAvatarUrl = prefs.getString(LoginActivity.KEY_USER_AVATAR_URL, "");
        }
    }

    private void resolveTeacherIdIfNeeded() {
        if (currentUserId < 0 || metaDbHelper == null) {
            return;
        }
        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        try (Cursor c = db.rawQuery(
                "SELECT id FROM teachers WHERE user_id = ? LIMIT 1",
                new String[]{String.valueOf(currentUserId)}
        )) {
            if (c.moveToFirst()) {
                currentTeacherId = c.getInt(0);
            }
        } catch (Exception ignored) {
        }
    }

    private void initViews() {
        tvTchTasksScope = findViewById(R.id.tvTchTasksScope);
        tvTchTasksCountBadge = findViewById(R.id.tvTchTasksCountBadge);
        spTchTasksProjectFilter = findViewById(R.id.spTchTasksProjectFilter);
        etTchSearchTask = findViewById(R.id.etTchSearchTask);
        btnTchTaskFilterAll = findViewById(R.id.btnTchTaskFilterAll);
        btnTchTaskFilterPending = findViewById(R.id.btnTchTaskFilterPending);
        btnTchTaskFilterInProgress = findViewById(R.id.btnTchTaskFilterInProgress);
        btnTchTaskFilterCompleted = findViewById(R.id.btnTchTaskFilterCompleted);
        lvTeacherTasks = findViewById(R.id.lvTeacherTasks);
        llTchTasksEmpty = findViewById(R.id.llTchTasksEmpty);
        fabTchAddTask = findViewById(R.id.fabTchAddTask);

        if (tvTchTasksScope != null) {
            String actor = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
            tvTchTasksScope.setText(actor + (isRootMode ? " [ROOT]" : "") + " · Assignments · Priorities · Deadlines");
        }

        adapter = new TeacherTaskAdapter();
        if (lvTeacherTasks != null) {
            lvTeacherTasks.setAdapter(adapter);
            if (llTchTasksEmpty != null) {
                lvTeacherTasks.setEmptyView(llTchTasksEmpty);
            }
        }
    }

    private void setupListeners() {
        if (spTchTasksProjectFilter != null) {
            spTchTasksProjectFilter.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
                @Override
                public void onItemSelected(AdapterView<?> parent, View view, int position, long id) {
                    if (position >= 0 && position < projectOptions.size()) {
                        int chosenId = projectOptions.get(position).id;
                        projectFilterId = chosenId;
                        if (chosenId >= 0) {
                            persistSelectedProject(chosenId);
                        }
                        reloadTasksAndList();
                    }
                }

                @Override
                public void onNothingSelected(AdapterView<?> parent) {
                }
            });
        }

        if (btnTchTaskFilterAll != null) {
            btnTchTaskFilterAll.setOnClickListener(v -> {
                activeStatusFilter = "All";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchTaskFilterPending != null) {
            btnTchTaskFilterPending.setOnClickListener(v -> {
                activeStatusFilter = "Pending";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchTaskFilterInProgress != null) {
            btnTchTaskFilterInProgress.setOnClickListener(v -> {
                activeStatusFilter = "In Progress";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchTaskFilterCompleted != null) {
            btnTchTaskFilterCompleted.setOnClickListener(v -> {
                activeStatusFilter = "Completed";
                updateFilterStyles();
                applyFilters();
            });
        }

        if (etTchSearchTask != null) {
            etTchSearchTask.addTextChangedListener(new TextWatcher() {
                @Override
                public void beforeTextChanged(CharSequence s, int start, int count, int after) {
                }

                @Override
                public void onTextChanged(CharSequence s, int start, int before, int count) {
                    activeSearchQuery = s != null ? s.toString().trim().toLowerCase(Locale.ROOT) : "";
                    applyFilters();
                }

                @Override
                public void afterTextChanged(Editable s) {
                }
            });
        }

        if (lvTeacherTasks != null) {
            lvTeacherTasks.setOnItemClickListener((parent, view, position, id) -> {
                if (position < 0 || position >= displayedTasks.size()) return;
                TeacherTaskRecord item = displayedTasks.get(position);
                persistSelectedProject(item.projectId);
                showEditTaskDialog(item);
            });
        }

        if (fabTchAddTask != null) {
            fabTchAddTask.setOnClickListener(v -> showAddTaskDialog());
        }

        updateFilterStyles();
    }

    private void updateFilterStyles() {
        styleFilterButton(btnTchTaskFilterAll, "All".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchTaskFilterPending, "Pending".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchTaskFilterInProgress, "In Progress".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchTaskFilterCompleted, "Completed".equalsIgnoreCase(activeStatusFilter));
    }

    private void styleFilterButton(Button btn, boolean active) {
        if (btn == null) return;
        if (active) {
            btn.setBackgroundTintList(android.content.res.ColorStateList.valueOf(Color.parseColor("#FFFFFF")));
            btn.setTextColor(Color.parseColor("#004C99"));
        } else {
            btn.setBackgroundTintList(android.content.res.ColorStateList.valueOf(Color.parseColor("#1E60A8")));
            btn.setTextColor(Color.parseColor("#E2E8F0"));
        }
    }

    private void loadProjectFilterOptions() {
        projectOptions.clear();
        projectOptions.add(new ProjectOption(-1, "All Supervised Projects"));

        if (metaDbHelper != null) {
            SQLiteDatabase db = metaDbHelper.getReadableDatabase();
            String sql;
            String[] args;
            if (currentTeacherId >= 0 && !isRootMode) {
                sql = "SELECT id, name FROM projects WHERE supervisor_id = ? ORDER BY id ASC";
                args = new String[]{String.valueOf(currentTeacherId)};
            } else {
                sql = "SELECT id, name FROM projects ORDER BY id ASC";
                args = null;
            }
            try (Cursor c = db.rawQuery(sql, args)) {
                while (c.moveToNext()) {
                    projectOptions.add(new ProjectOption(c.getInt(0), c.getString(1)));
                }
            } catch (Exception ignored) {
            }
        }

        int targetPos = 0;
        if (projectFilterId >= 0) {
            for (int i = 1; i < projectOptions.size(); i++) {
                if (projectOptions.get(i).id == projectFilterId) {
                    targetPos = i;
                    break;
                }
            }
        }
        projectFilterId = projectOptions.get(targetPos).id;

        if (spTchTasksProjectFilter != null) {
            List<String> labels = new ArrayList<>();
            for (ProjectOption opt : projectOptions) {
                labels.add(opt.name);
            }
            ArrayAdapter<String> spAdapter = new ArrayAdapter<>(
                    this, android.R.layout.simple_spinner_item, labels
            );
            spAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
            spTchTasksProjectFilter.setAdapter(spAdapter);
            spTchTasksProjectFilter.setSelection(targetPos, false);
        }
    }

    private void loadGroupsAndStudentsForProject(int projectId) {
        groupOptions.clear();
        groupOptions.add(new GroupOption(-1, "Unassigned Team"));

        studentOptions.clear();
        studentOptions.add(new StudentOption(-1, -1, "Unassigned"));

        if (metaDbHelper == null) return;
        SQLiteDatabase db = metaDbHelper.getReadableDatabase();

        if (projectId >= 0) {
            try (Cursor c = db.rawQuery(
                    "SELECT id, name FROM \"groups\" WHERE project_id = ? ORDER BY id ASC",
                    new String[]{String.valueOf(projectId)}
            )) {
                while (c.moveToNext()) {
                    groupOptions.add(new GroupOption(c.getInt(0), c.getString(1)));
                }
            } catch (Exception ignored) {
            }
        }

        try (Cursor c = db.rawQuery(
                "SELECT s.id, COALESCE(s.user_id, -1), COALESCE(u.username, s.student_number), COALESCE(s.student_number, '') " +
                        "FROM students s LEFT JOIN users u ON u.id = s.user_id ORDER BY s.id ASC",
                null
        )) {
            while (c.moveToNext()) {
                String name = c.getString(2);
                String stuNo = c.getString(3);
                String label = !TextUtils.isEmpty(stuNo) ? name + " (" + stuNo + ")" : name;
                studentOptions.add(new StudentOption(c.getInt(0), c.getInt(1), label));
            }
        } catch (Exception ignored) {
        }
    }

    private void reloadTasksAndList() {
        loadTasksFromDb();
        applyFilters();
    }

    private void loadTasksFromDb() {
        allTasks.clear();
        if (metaDbHelper == null) return;

        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        StringBuilder sql = new StringBuilder(
                "SELECT t.id, " +
                        "t.project_id, " +
                        "COALESCE(p.name, 'Unassigned Project') AS project_name, " +
                        "t.group_id, " +
                        "COALESCE(g.name, 'Unassigned Team') AS group_name, " +
                        "t.assigned_student_id, " +
                        "COALESCE(u.username, s.student_number, 'Unassigned') AS assignee_name, " +
                        "COALESCE(s.user_id, -1) AS assignee_user_id, " +
                        "COALESCE(t.title, '') AS title, " +
                        "COALESCE(t.description, '') AS description, " +
                        "COALESCE(t.priority, 'Medium') AS priority, " +
                        "COALESCE(t.status, 'Pending') AS status, " +
                        "COALESCE(t.due_date, '') AS due_date " +
                        "FROM tasks t " +
                        "LEFT JOIN projects p ON p.id = t.project_id " +
                        "LEFT JOIN \"groups\" g ON g.id = t.group_id " +
                        "LEFT JOIN students s ON s.id = t.assigned_student_id " +
                        "LEFT JOIN users u ON u.id = s.user_id " +
                        "WHERE 1=1 "
        );

        List<String> argsList = new ArrayList<>();
        if (currentTeacherId >= 0 && !isRootMode) {
            sql.append("AND p.supervisor_id = ? ");
            argsList.add(String.valueOf(currentTeacherId));
        }
        if (projectFilterId >= 0) {
            sql.append("AND t.project_id = ? ");
            argsList.add(String.valueOf(projectFilterId));
        }
        sql.append("ORDER BY t.id DESC");

        try (Cursor c = db.rawQuery(sql.toString(), argsList.toArray(new String[0]))) {
            while (c.moveToNext()) {
                allTasks.add(new TeacherTaskRecord(
                        c.getInt(c.getColumnIndexOrThrow("id")),
                        c.getInt(c.getColumnIndexOrThrow("project_id")),
                        c.getString(c.getColumnIndexOrThrow("project_name")),
                        c.isNull(c.getColumnIndexOrThrow("group_id")) ? -1 : c.getInt(c.getColumnIndexOrThrow("group_id")),
                        c.getString(c.getColumnIndexOrThrow("group_name")),
                        c.isNull(c.getColumnIndexOrThrow("assigned_student_id")) ? -1 : c.getInt(c.getColumnIndexOrThrow("assigned_student_id")),
                        c.getString(c.getColumnIndexOrThrow("assignee_name")),
                        c.getInt(c.getColumnIndexOrThrow("assignee_user_id")),
                        c.getString(c.getColumnIndexOrThrow("title")),
                        c.getString(c.getColumnIndexOrThrow("description")),
                        c.getString(c.getColumnIndexOrThrow("priority")),
                        c.getString(c.getColumnIndexOrThrow("status")),
                        c.getString(c.getColumnIndexOrThrow("due_date"))
                ));
            }
        } catch (Exception e) {
            Toast.makeText(this, "Failed to load tasks", Toast.LENGTH_SHORT).show();
        }
    }

    private void applyFilters() {
        displayedTasks.clear();
        for (TeacherTaskRecord item : allTasks) {
            boolean matchesStatus = "All".equalsIgnoreCase(activeStatusFilter)
                    || activeStatusFilter.equalsIgnoreCase(item.status);
            boolean matchesQuery = TextUtils.isEmpty(activeSearchQuery)
                    || item.title.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.description.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.assigneeName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.groupName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.projectName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.priority.toLowerCase(Locale.ROOT).contains(activeSearchQuery);

            if (matchesStatus && matchesQuery) {
                displayedTasks.add(item);
            }
        }

        if (tvTchTasksCountBadge != null) {
            String badge = "All".equalsIgnoreCase(activeStatusFilter)
                    ? displayedTasks.size() + " All"
                    : displayedTasks.size() + " " + activeStatusFilter;
            tvTchTasksCountBadge.setText(badge);
        }

        if (adapter != null) {
            adapter.notifyDataSetChanged();
        }
    }

    private void updateTaskStatusOnly(TeacherTaskRecord item, String newStatus) {
        if (metaDbHelper == null) return;
        metaDbHelper.updateTaskStatus(item.id, newStatus);

        if (item.groupId >= 0) {
            String now = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());
            String actor = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
            metaDbHelper.insertChatMessage(
                    item.groupId,
                    currentUserId,
                    actor,
                    "system",
                    "Task [" + item.title + "] status updated to " + newStatus,
                    null,
                    now
            );
        }

        reloadTasksAndList();
        Toast.makeText(this, item.title + " -> " + newStatus, Toast.LENGTH_SHORT).show();
    }

    private void showEditTaskDialog(TeacherTaskRecord item) {
        if (metaDbHelper == null) return;
        loadGroupsAndStudentsForProject(item.projectId);

        int pad = (int) (16 * getResources().getDisplayMetrics().density);
        LinearLayout form = new LinearLayout(this);
        form.setOrientation(LinearLayout.VERTICAL);
        form.setPadding(pad, pad, pad, pad);

        Spinner spStatus = new Spinner(this);
        ArrayAdapter<String> stAdapter = new ArrayAdapter<>(
                this, android.R.layout.simple_spinner_item, TASK_STATUSES
        );
        stAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spStatus.setAdapter(stAdapter);
        for (int i = 0; i < TASK_STATUSES.length; i++) {
            if (TASK_STATUSES[i].equalsIgnoreCase(item.status)) {
                spStatus.setSelection(i);
                break;
            }
        }

        Spinner spPriority = new Spinner(this);
        ArrayAdapter<String> prAdapter = new ArrayAdapter<>(
                this, android.R.layout.simple_spinner_item, TASK_PRIORITIES
        );
        prAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spPriority.setAdapter(prAdapter);
        for (int i = 0; i < TASK_PRIORITIES.length; i++) {
            if (TASK_PRIORITIES[i].equalsIgnoreCase(item.priority)) {
                spPriority.setSelection(i);
                break;
            }
        }

        Spinner spStudent = new Spinner(this);
        List<String> stuLabels = new ArrayList<>();
        int defaultStuIdx = 0;
        for (int i = 0; i < studentOptions.size(); i++) {
            stuLabels.add(studentOptions.get(i).label);
            if (studentOptions.get(i).studentId == item.assignedStudentId) {
                defaultStuIdx = i;
            }
        }
        ArrayAdapter<String> sAdapter = new ArrayAdapter<>(
                this, android.R.layout.simple_spinner_item, stuLabels
        );
        sAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spStudent.setAdapter(sAdapter);
        spStudent.setSelection(defaultStuIdx);

        EditText etDue = new EditText(this);
        etDue.setHint("Due Date (YYYY-MM-DD)");
        etDue.setText(item.dueDate);
        etDue.setSingleLine(true);

        form.addView(spStatus);
        form.addView(spPriority);
        form.addView(spStudent);
        form.addView(etDue);

        new AlertDialog.Builder(this)
                .setTitle("Edit · " + item.title)
                .setView(form)
                .setPositiveButton("Save", (d, w) -> {
                    String chosenStatus = (String) spStatus.getSelectedItem();
                    String chosenPriority = (String) spPriority.getSelectedItem();
                    StudentOption chosenStu = studentOptions.get(Math.max(0, spStudent.getSelectedItemPosition()));
                    String due = etDue.getText().toString().trim();

                    ContentValues cv = new ContentValues();
                    cv.put("status", chosenStatus);
                    cv.put("priority", chosenPriority);
                    if (chosenStu.studentId > 0) {
                        cv.put("assigned_student_id", chosenStu.studentId);
                    } else {
                        cv.putNull("assigned_student_id");
                    }
                    cv.put("due_date", TextUtils.isEmpty(due) ? null : due);

                    metaDbHelper.getWritableDatabase()
                            .update("tasks", cv, "id = ?", new String[]{String.valueOf(item.id)});

                    reloadTasksAndList();
                    Toast.makeText(this, "Task updated", Toast.LENGTH_SHORT).show();
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void showAddTaskDialog() {
        if (metaDbHelper == null) return;

        List<ProjectOption> selectableProjects = new ArrayList<>();
        for (ProjectOption opt : projectOptions) {
            if (opt.id >= 0) selectableProjects.add(opt);
        }
        if (selectableProjects.isEmpty()) {
            Toast.makeText(this, "No supervised project available", Toast.LENGTH_SHORT).show();
            return;
        }

        int defaultProjIdx = 0;
        for (int i = 0; i < selectableProjects.size(); i++) {
            if (selectableProjects.get(i).id == selectedProjectId) {
                defaultProjIdx = i;
                break;
            }
        }
        loadGroupsAndStudentsForProject(selectableProjects.get(defaultProjIdx).id);

        int pad = (int) (16 * getResources().getDisplayMetrics().density);
        LinearLayout form = new LinearLayout(this);
        form.setOrientation(LinearLayout.VERTICAL);
        form.setPadding(pad, pad, pad, pad);

        Spinner spProj = new Spinner(this);
        List<String> projNames = new ArrayList<>();
        for (ProjectOption p : selectableProjects) projNames.add(p.name);
        ArrayAdapter<String> pAdapter = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, projNames);
        pAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spProj.setAdapter(pAdapter);
        spProj.setSelection(defaultProjIdx);

        Spinner spGroup = new Spinner(this);
        List<String> groupNames = new ArrayList<>();
        for (GroupOption g : groupOptions) groupNames.add(g.name);
        ArrayAdapter<String> gAdapter = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, groupNames);
        gAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spGroup.setAdapter(gAdapter);

        Spinner spStudent = new Spinner(this);
        List<String> stuNames = new ArrayList<>();
        for (StudentOption s : studentOptions) stuNames.add(s.label);
        ArrayAdapter<String> sAdapter = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, stuNames);
        sAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spStudent.setAdapter(sAdapter);

        Spinner spPriority = new Spinner(this);
        ArrayAdapter<String> prAdapter = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, TASK_PRIORITIES);
        prAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spPriority.setAdapter(prAdapter);
        spPriority.setSelection(1);

        spProj.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
            @Override
            public void onItemSelected(AdapterView<?> parent, View view, int pos, long id) {
                loadGroupsAndStudentsForProject(selectableProjects.get(pos).id);
                groupNames.clear();
                for (GroupOption g : groupOptions) groupNames.add(g.name);
                gAdapter.notifyDataSetChanged();
                spGroup.setSelection(0);
            }

            @Override
            public void onNothingSelected(AdapterView<?> parent) {
            }
        });

        EditText etTitle = new EditText(this);
        etTitle.setHint("Task Title (e.g. Complete API Integration Test)");
        etTitle.setSingleLine(true);

        EditText etDesc = new EditText(this);
        etDesc.setHint("Task Description");

        EditText etDue = new EditText(this);
        etDue.setHint("Due Date (YYYY-MM-DD, e.g. 2026-12-22)");
        etDue.setSingleLine(true);

        form.addView(spProj);
        form.addView(spGroup);
        form.addView(spStudent);
        form.addView(spPriority);
        form.addView(etTitle);
        form.addView(etDesc);
        form.addView(etDue);

        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle("Assign Task")
                .setView(form)
                .setPositiveButton("Create", null)
                .setNegativeButton("Cancel", null)
                .create();

        dialog.setOnShowListener(d -> dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String title = etTitle.getText().toString().trim();
            if (TextUtils.isEmpty(title)) {
                etTitle.setError("Task title is required");
                etTitle.requestFocus();
                return;
            }
            ProjectOption chosenProj = selectableProjects.get(Math.max(0, spProj.getSelectedItemPosition()));
            GroupOption chosenGrp = groupOptions.get(Math.max(0, spGroup.getSelectedItemPosition()));
            StudentOption chosenStu = studentOptions.get(Math.max(0, spStudent.getSelectedItemPosition()));
            String priority = (String) spPriority.getSelectedItem();
            String desc = etDesc.getText().toString().trim();
            String due = etDue.getText().toString().trim();

            long rowId = metaDbHelper.insertTask(
                    chosenProj.id,
                    chosenGrp.id >= 0 ? chosenGrp.id : null,
                    chosenStu.studentId >= 0 ? chosenStu.studentId : null,
                    title,
                    TextUtils.isEmpty(desc) ? null : desc,
                    priority,
                    "Pending",
                    TextUtils.isEmpty(due) ? null : due
            );

            if (rowId > 0) {
                if (chosenStu.userId >= 0) {
                    String now = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());
                    ContentValues notifCv = new ContentValues();
                    notifCv.put("user_id", chosenStu.userId);
                    notifCv.put("title", "New Task Assigned");
                    notifCv.put("body", title + (!TextUtils.isEmpty(due) ? " (Due: " + due + ")" : ""));
                    notifCv.put("target_type", "task");
                    notifCv.put("target_id", (int) rowId);
                    notifCv.put("is_read", 0);
                    notifCv.put("created_at", now);
                    metaDbHelper.getWritableDatabase().insert("notifications", null, notifCv);
                }

                persistSelectedProject(chosenProj.id);
                reloadTasksAndList();
                dialog.dismiss();
                Toast.makeText(this, "Task assigned", Toast.LENGTH_SHORT).show();
            } else {
                Toast.makeText(this, "Failed to create task", Toast.LENGTH_SHORT).show();
            }
        }));

        dialog.show();
    }

    private void persistSelectedProject(int projectId) {
        if (projectId < 0) return;
        selectedProjectId = projectId;
        getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE)
                .edit()
                .putInt(StuHomeActivity.EXTRA_PROJECT_ID, selectedProjectId)
                .apply();
    }

    private static class ProjectOption {
        final int id;
        final String name;

        ProjectOption(int id, String name) {
            this.id = id;
            this.name = name;
        }
    }

    private static class GroupOption {
        final int id;
        final String name;

        GroupOption(int id, String name) {
            this.id = id;
            this.name = name;
        }
    }

    private static class StudentOption {
        final int studentId;
        final int userId;
        final String label;

        StudentOption(int studentId, int userId, String label) {
            this.studentId = studentId;
            this.userId = userId;
            this.label = label;
        }
    }

    private static class TeacherTaskRecord {
        final int id;
        final int projectId;
        final String projectName;
        final int groupId;
        final String groupName;
        final int assignedStudentId;
        final String assigneeName;
        final int assigneeUserId;
        final String title;
        final String description;
        final String priority;
        final String status;
        final String dueDate;

        TeacherTaskRecord(int id, int projectId, String projectName, int groupId, String groupName,
                          int assignedStudentId, String assigneeName, int assigneeUserId,
                          String title, String description, String priority, String status, String dueDate) {
            this.id = id;
            this.projectId = projectId;
            this.projectName = projectName;
            this.groupId = groupId;
            this.groupName = groupName;
            this.assignedStudentId = assignedStudentId;
            this.assigneeName = assigneeName;
            this.assigneeUserId = assigneeUserId;
            this.title = title;
            this.description = description;
            this.priority = priority;
            this.status = status;
            this.dueDate = dueDate;
        }
    }

    private class TeacherTaskAdapter extends BaseAdapter {

        @Override
        public int getCount() {
            return displayedTasks.size();
        }

        @Override
        public TeacherTaskRecord getItem(int position) {
            return displayedTasks.get(position);
        }

        @Override
        public long getItemId(int position) {
            return displayedTasks.get(position).id;
        }

        @Override
        public View getView(int position, View convertView, ViewGroup parent) {
            View row = convertView;
            if (row == null) {
                row = LayoutInflater.from(parent.getContext())
                        .inflate(R.layout.item_teacher_task, parent, false);
            }

            TeacherTaskRecord item = getItem(position);

            TextView tvTitle = row.findViewById(R.id.tvTchTaskTitle);
            TextView tvStatus = row.findViewById(R.id.tvTchTaskStatus);
            TextView tvDesc = row.findViewById(R.id.tvTchTaskDescription);
            TextView tvMeta = row.findViewById(R.id.tvTchTaskAssigneeMeta);
            TextView tvProj = row.findViewById(R.id.tvTchTaskProject);
            Button btnComplete = row.findViewById(R.id.btnTchTaskComplete);
            Button btnInProgress = row.findViewById(R.id.btnTchTaskInProgress);
            Button btnEdit = row.findViewById(R.id.btnTchTaskEdit);

            if (tvTitle != null) tvTitle.setText(item.title);
            if (tvStatus != null) {
                tvStatus.setText(item.status);
                if ("Completed".equalsIgnoreCase(item.status)) {
                    tvStatus.setBackgroundColor(Color.parseColor("#DCFCE7"));
                    tvStatus.setTextColor(Color.parseColor("#166534"));
                } else if ("In Progress".equalsIgnoreCase(item.status)) {
                    tvStatus.setBackgroundColor(Color.parseColor("#E0F2FE"));
                    tvStatus.setTextColor(Color.parseColor("#004C99"));
                } else {
                    tvStatus.setBackgroundColor(Color.parseColor("#FEF3C7"));
                    tvStatus.setTextColor(Color.parseColor("#B45309"));
                }
            }
            if (tvDesc != null) {
                tvDesc.setText(!TextUtils.isEmpty(item.description) ? item.description : "No task description.");
            }
            if (tvMeta != null) {
                String duePart = !TextUtils.isEmpty(item.dueDate) ? " · Due: " + item.dueDate : "";
                tvMeta.setText("Assignee: " + item.assigneeName + " · " + item.groupName + " · " + item.priority + duePart);
            }
            if (tvProj != null) {
                tvProj.setText("Project: " + item.projectName);
            }

            if (btnComplete != null) {
                btnComplete.setOnClickListener(v -> {
                    persistSelectedProject(item.projectId);
                    updateTaskStatusOnly(item, "Completed");
                });
            }
            if (btnInProgress != null) {
                btnInProgress.setOnClickListener(v -> {
                    persistSelectedProject(item.projectId);
                    updateTaskStatusOnly(item, "In Progress");
                });
            }
            if (btnEdit != null) {
                btnEdit.setOnClickListener(v -> {
                    persistSelectedProject(item.projectId);
                    showEditTaskDialog(item);
                });
            }

            return row;
        }
    }
}
