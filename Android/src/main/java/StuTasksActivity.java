package com.example.teambox_alpha;

import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.os.Bundle;
import android.text.TextUtils;
import android.view.View;
import android.widget.AdapterView;
import android.widget.ArrayAdapter;
import android.widget.ImageButton;
import android.widget.ListView;
import android.widget.ProgressBar;
import android.widget.Spinner;
import android.widget.TextView;

import androidx.activity.EdgeToEdge;
import androidx.activity.result.ActivityResultLauncher;
import androidx.activity.result.contract.ActivityResultContracts;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import com.google.android.material.chip.ChipGroup;
import com.google.android.material.floatingactionbutton.FloatingActionButton;

import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

public class StuTasksActivity extends AppCompatActivity {

    public static final String EXTRA_TASK_ID = "task_id";
    public static final String EXTRA_TASK_TITLE = "task_title";
    public static final String EXTRA_TASK_DESCRIPTION = "task_description";
    public static final String EXTRA_TASK_PRIORITY = "task_priority";
    public static final String EXTRA_TASK_STATUS = "task_status";
    public static final String EXTRA_TASK_DUE_DATE = "task_due_date";
    public static final String EXTRA_TASK_ASSIGNEE = "task_assignee";
    public static final String EXTRA_TASK_COMMENT_COUNT = "task_comment_count";
    public static final String EXTRA_PROJECT_NAME = "project_name";

    private TeamBoxMetaDBhelper METAdbHelper;
    private int currentUserId = -1;
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private int currentStudentId = -1;
    private int selectedProjectId = -1;
    private String selectedProjectName = "";
    private boolean isUpdatingProjectSpinner = false;

    private ImageButton btBack;
    private Spinner spProject;
    private TextView tvTaskCount;
    private ProgressBar pbProgress2;
    private TextView tvProgress2;
    private ChipGroup cgTaskStatusFilter;
    private ListView lvStudentTasks;
    private FloatingActionButton fabAddStudentTask;

    private ArrayAdapter<String> taskAdapter;
    private final List<ProjectInfo> projects = new ArrayList<>();
    private final List<TaskItem> taskItems = new ArrayList<>();
    private final List<String> taskRows = new ArrayList<>();

    private final ActivityResultLauncher<Intent> newTaskLauncher =
            registerForActivityResult(new ActivityResultContracts.StartActivityForResult(), result -> {
                if (result.getResultCode() == RESULT_OK) {
                    loadProjectsIntoSpinner(selectedProjectId);
                    loadTasksForCurrentFilter();
                }
            });

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_stu_tasks);

        View rootView = findViewById(android.R.id.content);
        if (rootView != null) {
            ViewCompat.setOnApplyWindowInsetsListener(rootView, (v, insets) -> {
                Insets systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
                v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom);
                return insets;
            });
        }

        METAdbHelper = new TeamBoxMetaDBhelper(this);
        initViews();
        refreshSessionAndTasks(getIntent());
    }

    @Override
    protected void onNewIntent(@NonNull Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        refreshSessionAndTasks(intent);
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (METAdbHelper != null) {
            loadTasksForCurrentFilter();
        }
    }

    private void initViews() {
        btBack = findViewById(R.id.btBack);
        spProject = findViewById(R.id.spProject);
        tvTaskCount = findViewById(R.id.tvTaskCount);
        pbProgress2 = findViewById(R.id.pbProgress2);
        tvProgress2 = findViewById(R.id.tvProgress2);
        cgTaskStatusFilter = findViewById(R.id.cgTaskStatusFilter);
        lvStudentTasks = findViewById(R.id.lvStudentTasks);
        fabAddStudentTask = findViewById(R.id.fabAddStudentTask);

        if (btBack != null) {
            btBack.setOnClickListener(v -> finish());
        }

        if (spProject != null) {
            spProject.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
                @Override
                public void onItemSelected(AdapterView<?> parent, View view, int position, long id) {
                    if (isUpdatingProjectSpinner) {
                        return;
                    }
                    if (position >= 0 && position < projects.size()) {
                        ProjectInfo info = projects.get(position);
                        selectedProjectId = info.id;
                        selectedProjectName = info.name;
                        bindProjectProgress(info);
                        loadTasksForCurrentFilter();
                    }
                }

                @Override
                public void onNothingSelected(AdapterView<?> parent) {
                    // Keep current selection
                }
            });
        }

        if (cgTaskStatusFilter != null) {
            cgTaskStatusFilter.setOnCheckedStateChangeListener((group, checkedIds) -> loadTasksForCurrentFilter());
        }

        if (lvStudentTasks != null) {
            taskAdapter = new ArrayAdapter<>(
                    this,
                    android.R.layout.simple_list_item_1,
                    taskRows
            );
            lvStudentTasks.setAdapter(taskAdapter);
            lvStudentTasks.setOnItemClickListener((parent, view, position, id) -> {
                if (position >= 0 && position < taskItems.size()) {
                    TaskItem item = taskItems.get(position);
                    Intent detailIntent = new Intent(StuTasksActivity.this, StuTaskDetailActivity.class);
                    detailIntent.putExtra(LoginActivity.KEY_USER_ID, currentUserId);
                    detailIntent.putExtra(LoginActivity.KEY_USER_USERNAME, currentUsername);
                    detailIntent.putExtra(VerifyActivity.EXTRA_STUDENT_ID, currentStudentId);
                    detailIntent.putExtra("project_id", selectedProjectId);
                    detailIntent.putExtra(EXTRA_PROJECT_NAME, selectedProjectName);
                    detailIntent.putExtra(EXTRA_TASK_ID, item.id);
                    detailIntent.putExtra(EXTRA_TASK_TITLE, item.title);
                    detailIntent.putExtra(EXTRA_TASK_DESCRIPTION, item.description);
                    detailIntent.putExtra(EXTRA_TASK_PRIORITY, item.priority);
                    detailIntent.putExtra(EXTRA_TASK_STATUS, item.status);
                    detailIntent.putExtra(EXTRA_TASK_DUE_DATE, item.dueDate);
                    detailIntent.putExtra(EXTRA_TASK_ASSIGNEE, item.assigneeName);
                    detailIntent.putExtra(EXTRA_TASK_COMMENT_COUNT, item.commentCount);
                    detailIntent.putExtra("task_summary", taskRows.get(position));
                    startActivity(detailIntent);
                }
            });
        }

        if (fabAddStudentTask != null) {
            fabAddStudentTask.setOnClickListener(v -> {
                Intent addIntent = new Intent(StuTasksActivity.this, StuNewTaskActivity.class);
                addIntent.putExtra(LoginActivity.KEY_USER_ID, currentUserId);
                addIntent.putExtra(LoginActivity.KEY_USER_USERNAME, currentUsername);
                addIntent.putExtra(LoginActivity.KEY_USER_EMAIL, currentEmail);
                addIntent.putExtra(LoginActivity.KEY_USER_ROLE, currentRole);
                addIntent.putExtra(VerifyActivity.EXTRA_STUDENT_ID, currentStudentId);
                addIntent.putExtra("project_id", selectedProjectId);
                newTaskLauncher.launch(addIntent);
            });
        }
    }

    private void refreshSessionAndTasks(Intent intent) {
        loadSessionData(intent);
        resolveStudentIdByUserId(currentUserId);
        loadProjectsIntoSpinner(selectedProjectId);
        loadTasksForCurrentFilter();
    }

    private void loadSessionData(Intent intent) {
        SharedPreferences prefs = getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE);

        currentUserId = intent.getIntExtra(
                LoginActivity.KEY_USER_ID,
                prefs.getInt(LoginActivity.KEY_USER_ID, -1)
        );
        currentStudentId = intent.getIntExtra(
                VerifyActivity.EXTRA_STUDENT_ID,
                prefs.getInt(VerifyActivity.EXTRA_STUDENT_ID, -1)
        );

        currentUsername = intent.getStringExtra(LoginActivity.KEY_USER_USERNAME);
        if (TextUtils.isEmpty(currentUsername)) {
            currentUsername = prefs.getString(LoginActivity.KEY_USER_USERNAME, "");
        }

        currentEmail = intent.getStringExtra(LoginActivity.KEY_USER_EMAIL);
        if (TextUtils.isEmpty(currentEmail)) {
            currentEmail = prefs.getString(LoginActivity.KEY_USER_EMAIL, "");
        }

        currentRole = intent.getStringExtra(LoginActivity.KEY_USER_ROLE);
        if (TextUtils.isEmpty(currentRole)) {
            currentRole = prefs.getString(LoginActivity.KEY_USER_ROLE, "");
        }

        int intentProjectId = intent.getIntExtra("project_id", -1);
        if (intentProjectId >= 0) {
            selectedProjectId = intentProjectId;
        }
    }

    private void resolveStudentIdByUserId(int userId) {
        if (userId < 0) {
            currentStudentId = -1;
            return;
        }
        SQLiteDatabase METAdb = METAdbHelper.getReadableDatabase();
        String sql = "SELECT id FROM students WHERE user_id = ? LIMIT 1";
        try (Cursor cursor = METAdb.rawQuery(sql, new String[]{String.valueOf(userId)})) {
            if (cursor.moveToFirst()) {
                currentStudentId = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
            } else {
                currentStudentId = -1;
            }
        }
    }

    private void loadProjectsIntoSpinner(int preferredProjectId) {
        projects.clear();
        SQLiteDatabase db = METAdbHelper.getReadableDatabase();

        String sql;
        String[] args;
        if (currentStudentId >= 0) {
            sql = "SELECT DISTINCT p.id, p.name, COALESCE(p.progress, 0) AS progress " +
                    "FROM group_members gm " +
                    "INNER JOIN \"groups\" g ON g.id = gm.group_id " +
                    "INNER JOIN projects p ON p.id = g.project_id " +
                    "WHERE gm.student_id = ? " +
                    "ORDER BY p.id ASC";
            args = new String[]{String.valueOf(currentStudentId)};
        } else {
            sql = "SELECT id, name, COALESCE(progress, 0) AS progress FROM projects ORDER BY id ASC";
            args = null;
        }

        try (Cursor cursor = db.rawQuery(sql, args)) {
            while (cursor.moveToNext()) {
                int id = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
                String name = cursor.getString(cursor.getColumnIndexOrThrow("name"));
                int progress = cursor.getInt(cursor.getColumnIndexOrThrow("progress"));
                projects.add(new ProjectInfo(id, name, progress));
            }
        }

        List<String> titles = new ArrayList<>();
        int targetIndex = 0;
        for (int i = 0; i < projects.size(); i++) {
            ProjectInfo p = projects.get(i);
            titles.add(p.name);
            if (p.id == preferredProjectId) {
                targetIndex = i;
            }
        }
        if (titles.isEmpty()) {
            titles.add("No Projects");
        }

        if (spProject != null) {
            isUpdatingProjectSpinner = true;
            ArrayAdapter<String> adapter = new ArrayAdapter<>(
                    this,
                    android.R.layout.simple_spinner_item,
                    titles
            );
            adapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
            spProject.setAdapter(adapter);
            if (!projects.isEmpty()) {
                spProject.setSelection(targetIndex, false);
            }
            isUpdatingProjectSpinner = false;
        }

        if (!projects.isEmpty()) {
            ProjectInfo chosen = projects.get(targetIndex);
            selectedProjectId = chosen.id;
            selectedProjectName = chosen.name;
            bindProjectProgress(chosen);
        } else {
            selectedProjectId = -1;
            selectedProjectName = "";
            if (pbProgress2 != null) pbProgress2.setProgress(0);
            if (tvProgress2 != null) tvProgress2.setText("0.00%");
        }
    }

    private void bindProjectProgress(ProjectInfo info) {
        if (pbProgress2 != null) {
            pbProgress2.setProgress(info.progress);
        }
        if (tvProgress2 != null) {
            tvProgress2.setText(String.format(Locale.getDefault(), "%.2f%%", (double) info.progress));
        }
    }

    private void loadTasksForCurrentFilter() {
        taskItems.clear();
        taskRows.clear();

        String activeFilter = "All";
        if (cgTaskStatusFilter != null) {
            int checkedId = cgTaskStatusFilter.getCheckedChipId();
            if (checkedId == R.id.chipFilterMine) {
                activeFilter = "Assigned to Me";
            } else if (checkedId == R.id.chipFilterPending) {
                activeFilter = "Pending";
            } else if (checkedId == R.id.chipFilterInProgress) {
                activeFilter = "In Progress";
            } else if (checkedId == R.id.chipFilterCompleted) {
                activeFilter = "Completed";
            }
        }

        if (selectedProjectId >= 0) {
            SQLiteDatabase db = METAdbHelper.getReadableDatabase();
            StringBuilder sql = new StringBuilder(
                    "SELECT t.id, t.title, COALESCE(t.description, '') AS description, " +
                            "COALESCE(t.priority, 'Medium') AS priority, t.status, " +
                            "COALESCE(t.due_date, '') AS due_date, " +
                            "COALESCE(u.username, '') AS assignee_name, " +
                            "(SELECT COUNT(*) FROM task_comments tc WHERE tc.task_id = t.id) AS comment_count " +
                            "FROM tasks t " +
                            "LEFT JOIN students s ON s.id = t.assigned_student_id " +
                            "LEFT JOIN users u ON u.id = s.user_id " +
                            "WHERE t.project_id = ?"
            );
            List<String> args = new ArrayList<>();
            args.add(String.valueOf(selectedProjectId));

            if ("Assigned to Me".equals(activeFilter)) {
                if (currentStudentId >= 0) {
                    sql.append(" AND t.assigned_student_id = ?");
                    args.add(String.valueOf(currentStudentId));
                } else {
                    sql.append(" AND 1 = 0");
                }
            } else if ("Pending".equals(activeFilter)
                    || "In Progress".equals(activeFilter)
                    || "Completed".equals(activeFilter)) {
                sql.append(" AND t.status = ?");
                args.add(activeFilter);
            }

            sql.append(" ORDER BY t.id ASC");

            try (Cursor cursor = db.rawQuery(sql.toString(), args.toArray(new String[0]))) {
                while (cursor.moveToNext()) {
                    int id = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
                    String title = cursor.getString(cursor.getColumnIndexOrThrow("title"));
                    String description = cursor.getString(cursor.getColumnIndexOrThrow("description"));
                    String priority = cursor.getString(cursor.getColumnIndexOrThrow("priority"));
                    String status = cursor.getString(cursor.getColumnIndexOrThrow("status"));
                    String dueDate = cursor.getString(cursor.getColumnIndexOrThrow("due_date"));
                    String assigneeName = cursor.getString(cursor.getColumnIndexOrThrow("assignee_name"));
                    int commentCount = cursor.getInt(cursor.getColumnIndexOrThrow("comment_count"));

                    TaskItem item = new TaskItem(
                            id, title, description, priority, status, dueDate, assigneeName, commentCount
                    );
                    taskItems.add(item);

                    StringBuilder row = new StringBuilder(title)
                            .append(" [").append(status).append(" · ").append(priority).append("]");
                    if (!TextUtils.isEmpty(assigneeName)) {
                        row.append(" · ").append(assigneeName);
                    }
                    if (!TextUtils.isEmpty(dueDate)) {
                        row.append(" · Due: ").append(dueDate);
                    }
                    if (commentCount > 0) {
                        row.append(" · ").append(commentCount)
                                .append(commentCount == 1 ? " comment" : " comments");
                    }
                    taskRows.add(row.toString());
                }
            }
        }

        if (tvTaskCount != null) {
            tvTaskCount.setText(taskRows.size() + " Tasks");
        }
        if (taskAdapter != null) {
            taskAdapter.notifyDataSetChanged();
        }
    }

    private static class ProjectInfo {
        final int id;
        final String name;
        final int progress;

        ProjectInfo(int id, String name, int progress) {
            this.id = id;
            this.name = name;
            this.progress = progress;
        }
    }

    private static class TaskItem {
        final int id;
        final String title;
        final String description;
        final String priority;
        final String status;
        final String dueDate;
        final String assigneeName;
        final int commentCount;

        TaskItem(int id, String title, String description, String priority,
                 String status, String dueDate, String assigneeName, int commentCount) {
            this.id = id;
            this.title = title;
            this.description = description;
            this.priority = priority;
            this.status = status;
            this.dueDate = dueDate;
            this.assigneeName = assigneeName;
            this.commentCount = commentCount;
        }
    }
}
