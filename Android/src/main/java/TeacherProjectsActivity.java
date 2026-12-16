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
import android.text.InputType;
import android.text.TextUtils;
import android.text.TextWatcher;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.ArrayAdapter;
import android.widget.BaseAdapter;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ListView;
import android.widget.ProgressBar;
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

public class TeacherProjectsActivity extends AppCompatActivity {

    public static final String EXTRA_OPEN_CREATE_DIALOG = "open_create_dialog";

    private static final String[] PROJECT_STATUSES = {
            "Recruiting", "Waiting_Send", "Voting", "Executing", "Completed", "Archived"
    };

    private TeamBoxMetaDBhelper metaDbHelper;

    private int currentUserId = -1;
    private int currentTeacherId = -1;
    private int currentTwoFaEnabled = 1;
    private boolean isRootMode = false;
    private String rootTargetPortal = LoginActivity.PORTAL_TEACHER;
    private int selectedProjectId = -1;
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private String currentAvatarUrl = "";

    private TextView tvTchProjectsScope;
    private TextView tvTchProjectsCountBadge;
    private EditText etTchSearchProject;
    private Button btnTchFilterAll;
    private Button btnTchFilterExecuting;
    private Button btnTchFilterRecruiting;
    private Button btnTchFilterCompleted;
    private ListView lvTeacherProjects;
    private LinearLayout llTchProjectsEmpty;
    private FloatingActionButton fabTchNewProject;

    private String activeStatusFilter = "All";
    private String activeSearchQuery = "";

    private final List<TeacherProjectRecord> allProjects = new ArrayList<>();
    private final List<TeacherProjectRecord> displayedProjects = new ArrayList<>();
    private TeacherProjectAdapter adapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_teacher_projects);

        View root = findViewById(R.id.flTeacherProjectsRoot);
        if (root == null) {
            root = findViewById(android.R.id.content);
        }
        if (root != null) {
            ViewCompat.setOnApplyWindowInsetsListener(root, (v, insets) -> {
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
        reloadProjectsAndList();
        handleCreateDialogExtra(getIntent());
    }

    @Override
    protected void onNewIntent(@NonNull Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        loadSessionExtras(intent);
        resolveTeacherIdIfNeeded();
        reloadProjectsAndList();
        handleCreateDialogExtra(intent);
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (metaDbHelper != null) {
            resolveTeacherIdIfNeeded();
            reloadProjectsAndList();
        }
    }

    private void handleCreateDialogExtra(Intent intent) {
        if (intent != null && intent.getBooleanExtra(EXTRA_OPEN_CREATE_DIALOG, false)) {
            intent.removeExtra(EXTRA_OPEN_CREATE_DIALOG);
            if (fabTchNewProject != null) {
                fabTchNewProject.post(this::showCreateSupervisedProjectDialog);
            } else {
                showCreateSupervisedProjectDialog();
            }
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
                ? intent.getBooleanExtra(LoginActivity.EXTRA_IS_ROOT_MODE, prefs.getBoolean(LoginActivity.KEY_IS_ROOT_MODE, false))
                : prefs.getBoolean(LoginActivity.KEY_IS_ROOT_MODE, false);

        String extraPortal = intent != null ? intent.getStringExtra(LoginActivity.EXTRA_ROOT_TARGET_PORTAL) : null;
        rootTargetPortal = !TextUtils.isEmpty(extraPortal)
                ? extraPortal
                : prefs.getString(LoginActivity.KEY_ROOT_TARGET_PORTAL, LoginActivity.PORTAL_TEACHER);

        int prefProjectId = prefs.getInt(StuHomeActivity.EXTRA_PROJECT_ID, -1);
        int intentProjectId = intent != null ? intent.getIntExtra(StuHomeActivity.EXTRA_PROJECT_ID, -1) : -1;
        selectedProjectId = prefProjectId >= 0 ? prefProjectId : intentProjectId;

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
        tvTchProjectsScope = findViewById(R.id.tvTchProjectsScope);
        tvTchProjectsCountBadge = findViewById(R.id.tvTchProjectsCountBadge);
        etTchSearchProject = findViewById(R.id.etTchSearchProject);
        btnTchFilterAll = findViewById(R.id.btnTchFilterAll);
        btnTchFilterExecuting = findViewById(R.id.btnTchFilterExecuting);
        btnTchFilterRecruiting = findViewById(R.id.btnTchFilterRecruiting);
        btnTchFilterCompleted = findViewById(R.id.btnTchFilterCompleted);
        lvTeacherProjects = findViewById(R.id.lvTeacherProjects);
        llTchProjectsEmpty = findViewById(R.id.llTchProjectsEmpty);
        fabTchNewProject = findViewById(R.id.fabTchNewProject);

        if (tvTchProjectsScope != null) {
            String actor = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
            tvTchProjectsScope.setText(actor + (isRootMode ? " [ROOT]" : "") + " · Supervise & Review");
        }

        adapter = new TeacherProjectAdapter();
        if (lvTeacherProjects != null) {
            lvTeacherProjects.setAdapter(adapter);
            if (llTchProjectsEmpty != null) {
                lvTeacherProjects.setEmptyView(llTchProjectsEmpty);
            }
        }
    }

    private void setupListeners() {
        if (btnTchFilterAll != null) {
            btnTchFilterAll.setOnClickListener(v -> {
                activeStatusFilter = "All";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchFilterExecuting != null) {
            btnTchFilterExecuting.setOnClickListener(v -> {
                activeStatusFilter = "Executing";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchFilterRecruiting != null) {
            btnTchFilterRecruiting.setOnClickListener(v -> {
                activeStatusFilter = "Recruiting";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchFilterCompleted != null) {
            btnTchFilterCompleted.setOnClickListener(v -> {
                activeStatusFilter = "Completed";
                updateFilterStyles();
                applyFilters();
            });
        }

        if (etTchSearchProject != null) {
            etTchSearchProject.addTextChangedListener(new TextWatcher() {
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

        if (lvTeacherProjects != null) {
            lvTeacherProjects.setOnItemClickListener((parent, view, position, id) -> {
                if (position < 0 || position >= displayedProjects.size()) return;
                TeacherProjectRecord item = displayedProjects.get(position);
                persistSelectedProject(item.id);
                showProjectInspectionDialog(item);
            });
        }

        if (fabTchNewProject != null) {
            fabTchNewProject.setOnClickListener(v -> showCreateSupervisedProjectDialog());
        }

        updateFilterStyles();
    }

    private void updateFilterStyles() {
        styleFilterButton(btnTchFilterAll, "All".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchFilterExecuting, "Executing".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchFilterRecruiting, "Recruiting".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchFilterCompleted, "Completed".equalsIgnoreCase(activeStatusFilter));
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

    private void reloadProjectsAndList() {
        loadSupervisedProjectsFromDb();
        applyFilters();
    }

    private void loadSupervisedProjectsFromDb() {
        allProjects.clear();
        if (metaDbHelper == null) return;

        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        String sql;
        String[] args;

        if (currentTeacherId >= 0 && !isRootMode) {
            sql = "SELECT p.id, " +
                    "COALESCE(p.name, '') AS name, " +
                    "COALESCE(p.description, '') AS description, " +
                    "COALESCE(p.status, 'Recruiting') AS status, " +
                    "COALESCE(p.progress, 0) AS progress, " +
                    "COALESCE(p.start_date, '') AS start_date, " +
                    "COALESCE(p.end_date, '') AS end_date, " +
                    "COALESCE(c.code, '') AS course_code, " +
                    "COALESCE(c.name, 'General') AS course_name, " +
                    "COALESCE(cl.class_code, '') AS class_code, " +
                    "(SELECT COUNT(*) FROM \"groups\" g WHERE g.project_id = p.id) AS team_count, " +
                    "(SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id AND t.status <> 'Completed') AS open_task_count, " +
                    "(SELECT COUNT(*) FROM files f WHERE f.project_id = p.id AND f.review_status = 'Pending Review') AS pending_review_count " +
                    "FROM projects p " +
                    "LEFT JOIN courses c ON c.id = p.course_id " +
                    "LEFT JOIN classes cl ON cl.id = p.class_id " +
                    "WHERE p.supervisor_id = ? " +
                    "ORDER BY p.id DESC";
            args = new String[]{String.valueOf(currentTeacherId)};
        } else {
            sql = "SELECT p.id, " +
                    "COALESCE(p.name, '') AS name, " +
                    "COALESCE(p.description, '') AS description, " +
                    "COALESCE(p.status, 'Recruiting') AS status, " +
                    "COALESCE(p.progress, 0) AS progress, " +
                    "COALESCE(p.start_date, '') AS start_date, " +
                    "COALESCE(p.end_date, '') AS end_date, " +
                    "COALESCE(c.code, '') AS course_code, " +
                    "COALESCE(c.name, 'General') AS course_name, " +
                    "COALESCE(cl.class_code, '') AS class_code, " +
                    "(SELECT COUNT(*) FROM \"groups\" g WHERE g.project_id = p.id) AS team_count, " +
                    "(SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id AND t.status <> 'Completed') AS open_task_count, " +
                    "(SELECT COUNT(*) FROM files f WHERE f.project_id = p.id AND f.review_status = 'Pending Review') AS pending_review_count " +
                    "FROM projects p " +
                    "LEFT JOIN courses c ON c.id = p.course_id " +
                    "LEFT JOIN classes cl ON cl.id = p.class_id " +
                    "ORDER BY p.id DESC";
            args = null;
        }

        try (Cursor cursor = db.rawQuery(sql, args)) {
            while (cursor.moveToNext()) {
                allProjects.add(new TeacherProjectRecord(
                        cursor.getInt(cursor.getColumnIndexOrThrow("id")),
                        cursor.getString(cursor.getColumnIndexOrThrow("name")),
                        cursor.getString(cursor.getColumnIndexOrThrow("description")),
                        cursor.getString(cursor.getColumnIndexOrThrow("status")),
                        cursor.getInt(cursor.getColumnIndexOrThrow("progress")),
                        cursor.getString(cursor.getColumnIndexOrThrow("start_date")),
                        cursor.getString(cursor.getColumnIndexOrThrow("end_date")),
                        cursor.getString(cursor.getColumnIndexOrThrow("course_code")),
                        cursor.getString(cursor.getColumnIndexOrThrow("course_name")),
                        cursor.getString(cursor.getColumnIndexOrThrow("class_code")),
                        cursor.getInt(cursor.getColumnIndexOrThrow("team_count")),
                        cursor.getInt(cursor.getColumnIndexOrThrow("open_task_count")),
                        cursor.getInt(cursor.getColumnIndexOrThrow("pending_review_count"))
                ));
            }
        } catch (Exception e) {
            Toast.makeText(this, "Failed to load supervised projects", Toast.LENGTH_SHORT).show();
        }
    }

    private void applyFilters() {
        displayedProjects.clear();
        for (TeacherProjectRecord item : allProjects) {
            boolean matchesStatus = "All".equalsIgnoreCase(activeStatusFilter)
                    || activeStatusFilter.equalsIgnoreCase(item.status);
            boolean matchesQuery = TextUtils.isEmpty(activeSearchQuery)
                    || item.name.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.description.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.courseCode.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.courseName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.classCode.toLowerCase(Locale.ROOT).contains(activeSearchQuery);

            if (matchesStatus && matchesQuery) {
                displayedProjects.add(item);
            }
        }

        if (tvTchProjectsCountBadge != null) {
            tvTchProjectsCountBadge.setText(displayedProjects.size() + " " + activeStatusFilter);
        }

        if (adapter != null) {
            adapter.notifyDataSetChanged();
        }
    }

    private void showProjectInspectionDialog(TeacherProjectRecord item) {
        String detail = "Status: " + item.status + "\n"
                + "Course / Class: " + item.courseCode + " (" + item.courseName + ") · " + item.classCode + "\n"
                + "Period: " + formatPeriod(item.startDate, item.endDate) + "\n"
                + "Progress: " + String.format(Locale.getDefault(), "%.2f%%", (double) item.progress) + "\n"
                + "Teams: " + item.teamCount + " | Open Tasks: " + item.openTaskCount + " | Pending Reviews: " + item.pendingReviewCount + "\n\n"
                + (TextUtils.isEmpty(item.description) ? "No description" : item.description);

        new AlertDialog.Builder(this)
                .setTitle("Inspect: " + item.name)
                .setMessage(detail)
                .setPositiveButton("Focus on Home", (d, w) -> {
                    persistSelectedProject(item.id);
                    finish();
                })
                .setNeutralButton("Guide / Status", (d, w) -> showGuideAndStatusDialog(item))
                .setNegativeButton("Close", null)
                .show();
    }

    private void showAssignTaskDialog(TeacherProjectRecord project) {
        if (metaDbHelper == null) return;

        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        List<Integer> groupIds = new ArrayList<>();
        List<String> groupLabels = new ArrayList<>();
        groupIds.add(-1);
        groupLabels.add("Unassigned Group");

        try (Cursor c = db.rawQuery(
                "SELECT id, name FROM \"groups\" WHERE project_id = ? ORDER BY id ASC",
                new String[]{String.valueOf(project.id)}
        )) {
            while (c.moveToNext()) {
                groupIds.add(c.getInt(0));
                groupLabels.add(c.getString(1));
            }
        }

        List<Integer> studentIds = new ArrayList<>();
        List<String> studentLabels = new ArrayList<>();
        studentIds.add(-1);
        studentLabels.add("Unassigned Student");

        try (Cursor c = db.rawQuery(
                "SELECT s.id, u.username, s.student_number FROM students s " +
                        "INNER JOIN users u ON u.id = s.user_id ORDER BY s.id ASC",
                null
        )) {
            while (c.moveToNext()) {
                studentIds.add(c.getInt(0));
                studentLabels.add(c.getString(1) + " (" + c.getString(2) + ")");
            }
        }

        int pad = (int) (16 * getResources().getDisplayMetrics().density);
        LinearLayout form = new LinearLayout(this);
        form.setOrientation(LinearLayout.VERTICAL);
        form.setPadding(pad, pad, pad, pad);

        EditText etTitle = new EditText(this);
        etTitle.setHint("Task Title (e.g. Revise ERD & API spec)");
        etTitle.setSingleLine(true);

        EditText etDesc = new EditText(this);
        etDesc.setHint("Supervisor instruction / notes");

        Spinner spGroup = new Spinner(this);
        ArrayAdapter<String> grpAdapter = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, groupLabels);
        grpAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spGroup.setAdapter(grpAdapter);

        Spinner spStudent = new Spinner(this);
        ArrayAdapter<String> stuAdapter = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, studentLabels);
        stuAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spStudent.setAdapter(stuAdapter);

        Spinner spPriority = new Spinner(this);
        ArrayAdapter<String> priAdapter = new ArrayAdapter<>(
                this, android.R.layout.simple_spinner_item, new String[]{"High", "Medium", "Low"}
        );
        priAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spPriority.setAdapter(priAdapter);

        EditText etDueDate = new EditText(this);
        etDueDate.setHint("Due Date (yyyy-MM-dd)");
        etDueDate.setText(new SimpleDateFormat("yyyy-MM-dd", Locale.getDefault()).format(new Date()));
        etDueDate.setSingleLine(true);

        form.addView(etTitle);
        form.addView(etDesc);
        form.addView(spGroup);
        form.addView(spStudent);
        form.addView(spPriority);
        form.addView(etDueDate);

        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle("Assign Task · " + project.name)
                .setView(form)
                .setPositiveButton("Assign", null)
                .setNegativeButton("Cancel", null)
                .create();

        dialog.setOnShowListener(d -> dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String title = etTitle.getText().toString().trim();
            if (TextUtils.isEmpty(title)) {
                etTitle.setError("Task title is required");
                etTitle.requestFocus();
                return;
            }
            String desc = etDesc.getText().toString().trim();
            int grpPos = Math.max(0, spGroup.getSelectedItemPosition());
            int stuPos = Math.max(0, spStudent.getSelectedItemPosition());
            String priority = (String) spPriority.getSelectedItem();
            String dueDate = etDueDate.getText().toString().trim();

            long insertedId = metaDbHelper.insertTask(
                    project.id,
                    groupIds.get(grpPos),
                    studentIds.get(stuPos),
                    title,
                    desc,
                    priority,
                    "Pending",
                    dueDate
            );
            if (insertedId > 0) {
                dialog.dismiss();
                reloadProjectsAndList();
                Toast.makeText(this, "Task assigned", Toast.LENGTH_SHORT).show();
            } else {
                Toast.makeText(this, "Failed to assign task", Toast.LENGTH_SHORT).show();
            }
        }));

        dialog.show();
    }

    private void showReviewFilesDialog(TeacherProjectRecord project) {
        if (metaDbHelper == null) return;
        SQLiteDatabase db = metaDbHelper.getReadableDatabase();

        List<Integer> fileIds = new ArrayList<>();
        List<String> fileLabels = new ArrayList<>();
        List<String> currentStatuses = new ArrayList<>();

        try (Cursor c = db.rawQuery(
                "SELECT id, file_name, version_label, uploader_name, review_status FROM files " +
                        "WHERE project_id = ? ORDER BY id DESC",
                new String[]{String.valueOf(project.id)}
        )) {
            while (c.moveToNext()) {
                fileIds.add(c.getInt(0));
                String fname = c.getString(1);
                String ver = c.getString(2);
                String uploader = c.getString(3);
                String st = c.getString(4);
                fileLabels.add(fname + " (" + ver + ") · " + uploader + " [" + st + "]");
                currentStatuses.add(st);
            }
        }

        if (fileIds.isEmpty()) {
            Toast.makeText(this, "No files found under this project", Toast.LENGTH_SHORT).show();
            return;
        }

        String[] reviewOptions = {"Approved", "Needs Revision", "Pending Review"};
        String[] itemsArray = fileLabels.toArray(new String[0]);

        new AlertDialog.Builder(this)
                .setTitle("Review Files · " + project.name)
                .setItems(itemsArray, (dialog, which) -> {
                    int targetFileId = fileIds.get(which);
                    int preselected = 0;
                    for (int i = 0; i < reviewOptions.length; i++) {
                        if (reviewOptions[i].equalsIgnoreCase(currentStatuses.get(which))) {
                            preselected = i;
                            break;
                        }
                    }
                    final int[] chosenStatusIdx = {preselected};
                    new AlertDialog.Builder(this)
                            .setTitle("Set Review Status")
                            .setSingleChoiceItems(reviewOptions, preselected, (d2, idx) -> chosenStatusIdx[0] = idx)
                            .setPositiveButton("Save", (d2, w2) -> {
                                ContentValues cv = new ContentValues();
                                cv.put("review_status", reviewOptions[chosenStatusIdx[0]]);
                                int rows = metaDbHelper.getWritableDatabase()
                                        .update("files", cv, "id = ?", new String[]{String.valueOf(targetFileId)});
                                if (rows > 0) {
                                    reloadProjectsAndList();
                                    Toast.makeText(
                                            this,
                                            "Updated to " + reviewOptions[chosenStatusIdx[0]],
                                            Toast.LENGTH_SHORT
                                    ).show();
                                }
                            })
                            .setNegativeButton("Cancel", null)
                            .show();
                })
                .setNegativeButton("Close", null)
                .show();
    }

    private void showGuideAndStatusDialog(TeacherProjectRecord project) {
        if (metaDbHelper == null) return;

        int pad = (int) (16 * getResources().getDisplayMetrics().density);
        LinearLayout form = new LinearLayout(this);
        form.setOrientation(LinearLayout.VERTICAL);
        form.setPadding(pad, pad, pad, pad);

        Spinner spStatus = new Spinner(this);
        ArrayAdapter<String> stAdapter = new ArrayAdapter<>(
                this, android.R.layout.simple_spinner_item, PROJECT_STATUSES
        );
        stAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spStatus.setAdapter(stAdapter);
        for (int i = 0; i < PROJECT_STATUSES.length; i++) {
            if (PROJECT_STATUSES[i].equalsIgnoreCase(project.status)) {
                spStatus.setSelection(i);
                break;
            }
        }

        EditText etProgress = new EditText(this);
        etProgress.setHint("Progress (0 - 100)");
        etProgress.setInputType(InputType.TYPE_CLASS_NUMBER);
        etProgress.setText(String.valueOf(project.progress));
        etProgress.setSingleLine(true);

        EditText etGuidanceNote = new EditText(this);
        etGuidanceNote.setHint("Guidance / inspection note (optional)");

        form.addView(spStatus);
        form.addView(etProgress);
        form.addView(etGuidanceNote);

        new AlertDialog.Builder(this)
                .setTitle("Guide & Status · " + project.name)
                .setView(form)
                .setPositiveButton("Update", (dialog, which) -> {
                    String newStatus = (String) spStatus.getSelectedItem();
                    int newProgress = project.progress;
                    try {
                        newProgress = Integer.parseInt(etProgress.getText().toString().trim());
                    } catch (NumberFormatException ignored) {
                    }
                    newProgress = Math.max(0, Math.min(100, newProgress));

                    ContentValues cv = new ContentValues();
                    cv.put("status", newStatus);
                    cv.put("progress", newProgress);
                    metaDbHelper.getWritableDatabase()
                            .update("projects", cv, "id = ?", new String[]{String.valueOf(project.id)});

                    String note = etGuidanceNote.getText().toString().trim();
                    if (!TextUtils.isEmpty(note)) {
                        postGuidanceToProjectGroups(project.id, note);
                    }

                    reloadProjectsAndList();
                    Toast.makeText(this, "Project updated", Toast.LENGTH_SHORT).show();
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void postGuidanceToProjectGroups(int projectId, String note) {
        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        String now = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());
        String sender = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
        try (Cursor c = db.rawQuery(
                "SELECT id FROM \"groups\" WHERE project_id = ?",
                new String[]{String.valueOf(projectId)}
        )) {
            while (c.moveToNext()) {
                int gid = c.getInt(0);
                metaDbHelper.insertChatMessage(
                        gid,
                        currentUserId,
                        sender,
                        "system",
                        "Supervisor Guidance: " + note,
                        null,
                        now
                );
            }
        }
    }

    private void showCreateSupervisedProjectDialog() {
        if (metaDbHelper == null) return;

        int pad = (int) (16 * getResources().getDisplayMetrics().density);
        LinearLayout form = new LinearLayout(this);
        form.setOrientation(LinearLayout.VERTICAL);
        form.setPadding(pad, pad, pad, pad);

        EditText etName = new EditText(this);
        etName.setHint("Project Title");
        etName.setSingleLine(true);

        EditText etDesc = new EditText(this);
        etDesc.setHint("Project Scope / Supervision Notes");

        Spinner spStatus = new Spinner(this);
        ArrayAdapter<String> stAdapter = new ArrayAdapter<>(
                this, android.R.layout.simple_spinner_item, PROJECT_STATUSES
        );
        stAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spStatus.setAdapter(stAdapter);
        spStatus.setSelection(0);

        form.addView(etName);
        form.addView(etDesc);
        form.addView(spStatus);

        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle("New Supervised Project")
                .setView(form)
                .setPositiveButton("Create", null)
                .setNegativeButton("Cancel", null)
                .create();

        dialog.setOnShowListener(d -> dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String name = etName.getText().toString().trim();
            if (TextUtils.isEmpty(name)) {
                etName.setError("Project title is required");
                etName.requestFocus();
                return;
            }
            String desc = etDesc.getText().toString().trim();
            String status = (String) spStatus.getSelectedItem();
            int supervisorId = currentTeacherId >= 0 ? currentTeacherId : 1;
            String today = new SimpleDateFormat("yyyy-MM-dd", Locale.getDefault()).format(new Date());

            long newId = metaDbHelper.insertProject(
                    name, desc, 1, 4, supervisorId, status, today, "", 0
            );
            if (newId > 0) {
                persistSelectedProject((int) newId);
                activeStatusFilter = "All";
                updateFilterStyles();
                reloadProjectsAndList();
                if (lvTeacherProjects != null && !displayedProjects.isEmpty()) {
                    lvTeacherProjects.smoothScrollToPosition(0);
                }
                dialog.dismiss();
                Toast.makeText(this, "Supervised project created", Toast.LENGTH_SHORT).show();
            } else {
                Toast.makeText(this, "Failed to create project", Toast.LENGTH_SHORT).show();
            }
        }));

        dialog.show();
    }

    private void persistSelectedProject(int projectId) {
        selectedProjectId = projectId;
        getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE)
                .edit()
                .putInt(StuHomeActivity.EXTRA_PROJECT_ID, selectedProjectId)
                .apply();
    }

    private String formatPeriod(String start, String end) {
        if (TextUtils.isEmpty(start) && TextUtils.isEmpty(end)) {
            return "Schedule TBD";
        }
        return start + " ~ " + end;
    }

    private static class TeacherProjectRecord {
        final int id;
        final String name;
        final String description;
        final String status;
        final int progress;
        final String startDate;
        final String endDate;
        final String courseCode;
        final String courseName;
        final String classCode;
        final int teamCount;
        final int openTaskCount;
        final int pendingReviewCount;

        TeacherProjectRecord(int id, String name, String description, String status, int progress,
                             String startDate, String endDate, String courseCode, String courseName,
                             String classCode, int teamCount, int openTaskCount, int pendingReviewCount) {
            this.id = id;
            this.name = name;
            this.description = description;
            this.status = status;
            this.progress = Math.max(0, Math.min(100, progress));
            this.startDate = startDate;
            this.endDate = endDate;
            this.courseCode = courseCode;
            this.courseName = courseName;
            this.classCode = classCode;
            this.teamCount = teamCount;
            this.openTaskCount = openTaskCount;
            this.pendingReviewCount = pendingReviewCount;
        }
    }

    private class TeacherProjectAdapter extends BaseAdapter {

        @Override
        public int getCount() {
            return displayedProjects.size();
        }

        @Override
        public TeacherProjectRecord getItem(int position) {
            return displayedProjects.get(position);
        }

        @Override
        public long getItemId(int position) {
            return displayedProjects.get(position).id;
        }

        @Override
        public View getView(int position, View convertView, ViewGroup parent) {
            View row = convertView;
            if (row == null) {
                row = LayoutInflater.from(parent.getContext())
                        .inflate(R.layout.item_teacher_project, parent, false);
            }

            TeacherProjectRecord item = getItem(position);

            TextView tvName = row.findViewById(R.id.tvTchProjName);
            TextView tvStatus = row.findViewById(R.id.tvTchProjStatus);
            TextView tvMeta = row.findViewById(R.id.tvTchProjMeta);
            TextView tvDesc = row.findViewById(R.id.tvTchProjDesc);
            TextView tvCounters = row.findViewById(R.id.tvTchProjCounters);
            TextView tvProgText = row.findViewById(R.id.tvTchProjProgressText);
            ProgressBar pbProg = row.findViewById(R.id.pbTchProjProgress);
            Button btnAssign = row.findViewById(R.id.btnTchAssignTask);
            Button btnReview = row.findViewById(R.id.btnTchReviewFiles);
            Button btnGuide = row.findViewById(R.id.btnTchGuideManage);

            if (tvName != null) tvName.setText(item.name);
            if (tvStatus != null) tvStatus.setText(item.status);
            if (tvMeta != null) {
                String coursePart = !TextUtils.isEmpty(item.courseCode)
                        ? item.courseCode + " · " + item.courseName
                        : item.courseName;
                String clsPart = !TextUtils.isEmpty(item.classCode) ? " · " + item.classCode : "";
                tvMeta.setText(coursePart + clsPart + " · " + formatPeriod(item.startDate, item.endDate));
            }
            if (tvDesc != null) {
                tvDesc.setText(TextUtils.isEmpty(item.description) ? "No description" : item.description);
            }
            if (tvCounters != null) {
                tvCounters.setText("Teams: " + item.teamCount
                        + " · Open Tasks: " + item.openTaskCount
                        + " · Pending Reviews: " + item.pendingReviewCount);
            }
            if (tvProgText != null) {
                tvProgText.setText(String.format(Locale.getDefault(), "%.2f%%", (double) item.progress));
            }
            if (pbProg != null) pbProg.setProgress(item.progress);

            if (btnAssign != null) {
                btnAssign.setOnClickListener(v -> {
                    persistSelectedProject(item.id);
                    showAssignTaskDialog(item);
                });
            }
            if (btnReview != null) {
                btnReview.setOnClickListener(v -> {
                    persistSelectedProject(item.id);
                    showReviewFilesDialog(item);
                });
            }
            if (btnGuide != null) {
                btnGuide.setOnClickListener(v -> {
                    persistSelectedProject(item.id);
                    showGuideAndStatusDialog(item);
                });
            }

            return row;
        }
    }
}
