package com.example.teambox_alpha;

import android.app.AlertDialog;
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
import android.widget.BaseAdapter;
import android.widget.Button;
import android.widget.EditText;
import android.widget.ListView;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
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

public class StuProjectsActivity extends AppCompatActivity {

    private TeamBoxMetaDBhelper metaDbHelper;

    private int currentUserId = -1;
    private int currentStudentId = -1;
    private int currentTwoFaEnabled = 1;
    private int selectedProjectId = -1;
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private String currentAvatarUrl = "";

    private TextView tvUItitle;
    private TextView tvCountBadge;
    private EditText etSearchProject;
    private Button btfAll;
    private Button btfExecuting;
    private Button btfRecruiting;
    private Button btfCompleted;
    private ListView lvStuProjects;
    private FloatingActionButton fabNewProject;

    private String activeStatusFilter = "All";
    private String activeSearchQuery = "";

    private final List<StudentProjectItem> allProjects = new ArrayList<>();
    private final List<StudentProjectItem> displayedProjects = new ArrayList<>();
    private ProjectListAdapter listAdapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_stu_projects);

        View root = findViewById(R.id.flStuProjects);
        if (root != null) {
            ViewCompat.setOnApplyWindowInsetsListener(root, (v, insets) -> {
                Insets systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
                v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom);
                return insets;
            });
        }

        if (getSupportActionBar() != null) {
            getSupportActionBar().hide();
        }

        metaDbHelper = new TeamBoxMetaDBhelper(this);
        loadSessionExtras(getIntent());
        resolveStudentIdIfNeeded();
        initViews();
        setupListeners();
        loadProjectsFromDb();
        applyFilters();
    }

    private void loadSessionExtras(Intent intent) {
        SharedPreferences prefs = getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE);
        currentUserId = intent.getIntExtra(
                LoginActivity.KEY_USER_ID,
                prefs.getInt(LoginActivity.KEY_USER_ID, -1)
        );
        currentStudentId = intent.getIntExtra(
                VerifyActivity.EXTRA_STUDENT_ID,
                prefs.getInt(VerifyActivity.EXTRA_STUDENT_ID, -1)
        );
        currentTwoFaEnabled = intent.getIntExtra(
                LoginActivity.KEY_TWO_FA_ENABLED,
                prefs.getInt(LoginActivity.KEY_TWO_FA_ENABLED, 1)
        );
        selectedProjectId = intent.getIntExtra(
                StuHomeActivity.EXTRA_PROJECT_ID,
                prefs.getInt(StuHomeActivity.EXTRA_PROJECT_ID, -1)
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

        currentAvatarUrl = intent.getStringExtra(LoginActivity.KEY_USER_AVATAR_URL);
        if (TextUtils.isEmpty(currentAvatarUrl)) {
            currentAvatarUrl = prefs.getString(LoginActivity.KEY_USER_AVATAR_URL, "");
        }
    }

    private void resolveStudentIdIfNeeded() {
        if (currentStudentId >= 0 || currentUserId < 0 || metaDbHelper == null) {
            return;
        }
        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        String sql = "SELECT id FROM students WHERE user_id = ? LIMIT 1";
        try (Cursor cursor = db.rawQuery(sql, new String[]{String.valueOf(currentUserId)})) {
            if (cursor.moveToFirst()) {
                currentStudentId = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
            }
        } catch (Exception ignored) {
        }
    }

    private void initViews() {
        tvUItitle = findViewById(R.id.tvUItitle);
        tvCountBadge = findViewById(R.id.tvCountBadge);
        etSearchProject = findViewById(R.id.etSearchProject);
        btfAll = findViewById(R.id.btfAll);
        btfExecuting = findViewById(R.id.btfExecuting);
        btfRecruiting = findViewById(R.id.btfRecruiting);
        btfCompleted = findViewById(R.id.btfCompleted);
        lvStuProjects = findViewById(R.id.lvStuProjects);
        fabNewProject = findViewById(R.id.fab_new_project);

        listAdapter = new ProjectListAdapter();
        if (lvStuProjects != null) {
            lvStuProjects.setAdapter(listAdapter);
        }
    }

    private void setupListeners() {
        if (btfAll != null) {
            btfAll.setOnClickListener(v -> {
                activeStatusFilter = "All";
                updateFilterButtonStyles();
                applyFilters();
            });
        }
        if (btfExecuting != null) {
            btfExecuting.setOnClickListener(v -> {
                activeStatusFilter = "Executing";
                updateFilterButtonStyles();
                applyFilters();
            });
        }
        if (btfRecruiting != null) {
            btfRecruiting.setOnClickListener(v -> {
                activeStatusFilter = "Recruiting";
                updateFilterButtonStyles();
                applyFilters();
            });
        }
        if (btfCompleted != null) {
            btfCompleted.setOnClickListener(v -> {
                activeStatusFilter = "Completed";
                updateFilterButtonStyles();
                applyFilters();
            });
        }

        if (etSearchProject != null) {
            etSearchProject.addTextChangedListener(new TextWatcher() {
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

        if (lvStuProjects != null) {
            lvStuProjects.setOnItemClickListener((parent, view, position, id) -> {
                if (position < 0 || position >= displayedProjects.size()) return;
                StudentProjectItem clicked = displayedProjects.get(position);
                openProjectDetail(clicked);
            });
        }

        if (fabNewProject != null) {
            fabNewProject.setOnClickListener(v -> showCreateProjectDialog());
        }

        updateFilterButtonStyles();
    }

    private void updateFilterButtonStyles() {
        styleFilterButton(btfAll, "All".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btfExecuting, "Executing".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btfRecruiting, "Recruiting".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btfCompleted, "Completed".equalsIgnoreCase(activeStatusFilter));
    }

    private void styleFilterButton(Button btn, boolean selected) {
        if (btn == null) return;
        if (selected) {
            btn.setBackgroundTintList(android.content.res.ColorStateList.valueOf(Color.parseColor("#004C99")));
            btn.setTextColor(Color.WHITE);
        } else {
            btn.setBackgroundTintList(android.content.res.ColorStateList.valueOf(Color.parseColor("#E5E7EB")));
            btn.setTextColor(Color.parseColor("#374151"));
        }
    }

    private void loadProjectsFromDb() {
        allProjects.clear();
        if (metaDbHelper == null) return;

        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        String sql;
        String[] args;

        if (currentStudentId >= 0) {
            sql = "SELECT DISTINCT p.id, " +
                    "COALESCE(p.name, '') AS name, " +
                    "COALESCE(p.description, '') AS description, " +
                    "COALESCE(p.status, 'Recruiting') AS status, " +
                    "COALESCE(p.progress, 0) AS progress, " +
                    "COALESCE(c.name, c.semester, 'General') AS category, " +
                    "COALESCE(p.start_date, '') AS start_date, " +
                    "COALESCE(p.end_date, '') AS end_date " +
                    "FROM group_members gm " +
                    "INNER JOIN \"groups\" g ON g.id = gm.group_id " +
                    "INNER JOIN projects p ON p.id = g.project_id " +
                    "LEFT JOIN courses c ON c.id = p.course_id " +
                    "WHERE gm.student_id = ? " +
                    "ORDER BY p.id DESC";
            args = new String[]{String.valueOf(currentStudentId)};
        } else {
            sql = "SELECT p.id, " +
                    "COALESCE(p.name, '') AS name, " +
                    "COALESCE(p.description, '') AS description, " +
                    "COALESCE(p.status, 'Recruiting') AS status, " +
                    "COALESCE(p.progress, 0) AS progress, " +
                    "COALESCE(c.name, c.semester, 'General') AS category, " +
                    "COALESCE(p.start_date, '') AS start_date, " +
                    "COALESCE(p.end_date, '') AS end_date " +
                    "FROM projects p " +
                    "LEFT JOIN courses c ON c.id = p.course_id " +
                    "ORDER BY p.id DESC";
            args = null;
        }

        try (Cursor cursor = db.rawQuery(sql, args)) {
            while (cursor.moveToNext()) {
                int id = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
                String name = cursor.getString(cursor.getColumnIndexOrThrow("name"));
                String desc = cursor.getString(cursor.getColumnIndexOrThrow("description"));
                String status = cursor.getString(cursor.getColumnIndexOrThrow("status"));
                int progress = cursor.getInt(cursor.getColumnIndexOrThrow("progress"));
                String category = cursor.getString(cursor.getColumnIndexOrThrow("category"));
                String startDate = cursor.getString(cursor.getColumnIndexOrThrow("start_date"));
                String endDate = cursor.getString(cursor.getColumnIndexOrThrow("end_date"));
                allProjects.add(new StudentProjectItem(
                        id, name, desc, status, progress, category, startDate, endDate
                ));
            }
        } catch (Exception e) {
            Toast.makeText(this, "Failed to load projects", Toast.LENGTH_SHORT).show();
        }
    }

    private void applyFilters() {
        displayedProjects.clear();
        for (StudentProjectItem item : allProjects) {
            boolean matchesStatus = "All".equalsIgnoreCase(activeStatusFilter)
                    || activeStatusFilter.equalsIgnoreCase(item.status);

            boolean matchesQuery = TextUtils.isEmpty(activeSearchQuery)
                    || item.name.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.category.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.description.toLowerCase(Locale.ROOT).contains(activeSearchQuery);

            if (matchesStatus && matchesQuery) {
                displayedProjects.add(item);
            }
        }

        if (tvCountBadge != null) {
            tvCountBadge.setText(displayedProjects.size() + " " + activeStatusFilter);
        }

        if (listAdapter != null) {
            listAdapter.notifyDataSetChanged();
        }
    }

    private void showCreateProjectDialog() {
        View dialogView = LayoutInflater.from(this).inflate(R.layout.dialog_create_project, null, false);
        EditText etName = dialogView.findViewById(R.id.etProjectName);
        EditText etDesc = dialogView.findViewById(R.id.etProjectDesc);

        if (etName == null || etDesc == null) {
            Toast.makeText(this, "Create project dialog layout missing", Toast.LENGTH_SHORT).show();
            return;
        }

        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle("New Project")
                .setView(dialogView)
                .setPositiveButton("Create", null)
                .setNegativeButton("Cancel", null)
                .create();

        dialog.setOnShowListener(d -> {
            Button btnCreate = dialog.getButton(AlertDialog.BUTTON_POSITIVE);
            btnCreate.setOnClickListener(v -> {
                String name = etName.getText().toString().trim();
                String desc = etDesc.getText().toString().trim();
                if (TextUtils.isEmpty(name)) {
                    etName.setError("Project title is required");
                    etName.requestFocus();
                    return;
                }
                if (insertProjectToDb(name, desc)) {
                    dialog.dismiss();
                }
            });
        });

        dialog.show();
    }

    private boolean insertProjectToDb(String name, String description) {
        if (metaDbHelper == null) return false;

        int studentClassId = resolveStudentClassId();
        int supervisorId = resolveDefaultSupervisorId();
        int courseId = resolveDefaultCourseId();
        String today = new SimpleDateFormat("yyyy-MM-dd", Locale.getDefault()).format(new Date());
        String initialStatus = "Recruiting";

        long newProjectId = metaDbHelper.insertProject(
                name,
                description,
                courseId,
                studentClassId,
                supervisorId,
                initialStatus,
                today,
                "",
                0
        );

        if (newProjectId <= 0) {
            Toast.makeText(this, "Unable to create project", Toast.LENGTH_SHORT).show();
            return false;
        }

        if (currentStudentId >= 0) {
            long newGroupId = metaDbHelper.insertGroup(
                    (int) newProjectId,
                    courseId,
                    name + " Team",
                    description,
                    "team",
                    currentStudentId,
                    currentStudentId,
                    4,
                    initialStatus
            );
            if (newGroupId > 0) {
                try {
                    metaDbHelper.insertGroupMember((int) newGroupId, currentStudentId, "leader");
                } catch (Exception ignored) {
                }
            }
        }

        selectedProjectId = (int) newProjectId;
        getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE)
                .edit()
                .putInt(StuHomeActivity.EXTRA_PROJECT_ID, selectedProjectId)
                .apply();

        activeStatusFilter = "All";
        updateFilterButtonStyles();
        loadProjectsFromDb();
        applyFilters();

        if (lvStuProjects != null && !displayedProjects.isEmpty()) {
            lvStuProjects.smoothScrollToPosition(0);
        }

        Toast.makeText(this, "Project created", Toast.LENGTH_SHORT).show();
        return true;
    }

    private int resolveStudentClassId() {
        if (currentStudentId >= 0 && metaDbHelper != null) {
            SQLiteDatabase db = metaDbHelper.getReadableDatabase();
            try (Cursor c = db.rawQuery(
                    "SELECT class_id FROM students WHERE id = ? LIMIT 1",
                    new String[]{String.valueOf(currentStudentId)}
            )) {
                if (c.moveToFirst() && !c.isNull(0)) {
                    return c.getInt(0);
                }
            } catch (Exception ignored) {
            }
        }
        return 4;
    }

    private int resolveDefaultSupervisorId() {
        if (metaDbHelper != null) {
            SQLiteDatabase db = metaDbHelper.getReadableDatabase();
            try (Cursor c = db.rawQuery("SELECT id FROM teachers ORDER BY id ASC LIMIT 1", null)) {
                if (c.moveToFirst()) {
                    return c.getInt(0);
                }
            } catch (Exception ignored) {
            }
        }
        return 1;
    }

    private int resolveDefaultCourseId() {
        if (metaDbHelper != null) {
            SQLiteDatabase db = metaDbHelper.getReadableDatabase();
            try (Cursor c = db.rawQuery("SELECT id FROM courses ORDER BY id ASC LIMIT 1", null)) {
                if (c.moveToFirst()) {
                    return c.getInt(0);
                }
            } catch (Exception ignored) {
            }
        }
        return 1;
    }

    private void openProjectDetail(StudentProjectItem item) {
        String period = (!TextUtils.isEmpty(item.startDate) || !TextUtils.isEmpty(item.endDate))
                ? item.startDate + " ~ " + item.endDate
                : "Ongoing";

        Intent intent = new Intent(StuProjectsActivity.this, ProjectDetailActivity.class);
        intent.putExtra(ProjectDetailActivity.EXTRA_PROJECT_ID, item.id);
        intent.putExtra(ProjectDetailActivity.EXTRA_PROJECT_NAME, item.name);
        intent.putExtra(ProjectDetailActivity.EXTRA_PROJECT_DESC, item.description);
        intent.putExtra(ProjectDetailActivity.EXTRA_PROJECT_PERIOD, period);
        intent.putExtra(ProjectDetailActivity.EXTRA_PROJECT_STATUS, item.status);
        intent.putExtra(ProjectDetailActivity.EXTRA_PROJECT_PROGRESS, item.progress);

        // 傳遞現有 Session / Student 資訊
        intent.putExtra(LoginActivity.KEY_USER_ID, currentUserId);
        intent.putExtra(LoginActivity.KEY_USER_USERNAME, currentUsername);
        intent.putExtra(LoginActivity.KEY_USER_EMAIL, currentEmail);
        intent.putExtra(LoginActivity.KEY_USER_ROLE, currentRole);
        intent.putExtra(LoginActivity.KEY_USER_AVATAR_URL, currentAvatarUrl);
        intent.putExtra(LoginActivity.KEY_TWO_FA_ENABLED, currentTwoFaEnabled);
        intent.putExtra(VerifyActivity.EXTRA_STUDENT_ID, currentStudentId);

        startActivity(intent);
    }

    private static class StudentProjectItem {
        final int id;
        final String name;
        final String description;
        final String status;
        final int progress;
        final String category;
        final String startDate;
        final String endDate;

        StudentProjectItem(
                int id,
                String name,
                String description,
                String status,
                int progress,
                String category,
                String startDate,
                String endDate
        ) {
            this.id = id;
            this.name = name;
            this.description = description;
            this.status = status;
            this.progress = Math.max(0, Math.min(100, progress));
            this.category = category;
            this.startDate = startDate;
            this.endDate = endDate;
        }
    }

    private class ProjectListAdapter extends BaseAdapter {

        @Override
        public int getCount() {
            return displayedProjects.size();
        }

        @Override
        public StudentProjectItem getItem(int position) {
            return displayedProjects.get(position);
        }

        @Override
        public long getItemId(int position) {
            return displayedProjects.get(position).id;
        }

        @Override
        public View getView(int position, View convertView, ViewGroup parent) {
            View rowView = convertView;
            if (rowView == null) {
                rowView = LayoutInflater.from(parent.getContext())
                        .inflate(R.layout.item_student_project, parent, false);
            }

            StudentProjectItem item = getItem(position);

            TextView tvProject = rowView.findViewById(R.id.tvProject);
            TextView tvProjectStatus = rowView.findViewById(R.id.tvProjectStatus);
            TextView tvCatPeriod = rowView.findViewById(R.id.tvCatPeriod);
            TextView tvProjectDesc = rowView.findViewById(R.id.tvProjectDesc);
            TextView tvProgressValue = rowView.findViewById(R.id.tvProgressValue);
            ProgressBar pbProjectProgress = rowView.findViewById(R.id.pbProjectProgress);

            if (tvProject != null) {
                tvProject.setText(item.name);
            }
            if (tvProjectStatus != null) {
                tvProjectStatus.setText(item.status);
            }
            if (tvCatPeriod != null) {
                String period = (!TextUtils.isEmpty(item.startDate) || !TextUtils.isEmpty(item.endDate))
                        ? item.startDate + "~" + item.endDate
                        : "Ongoing";
                tvCatPeriod.setText(item.category + " · " + period);
            }
            if (tvProjectDesc != null) {
                tvProjectDesc.setText(
                        TextUtils.isEmpty(item.description) ? "No description" : item.description
                );
            }
            if (tvProgressValue != null) {
                tvProgressValue.setText(String.format(Locale.getDefault(), "%.2f%%", (double) item.progress));
            }
            if (pbProjectProgress != null) {
                pbProjectProgress.setProgress(item.progress);
            }

            return rowView;
        }
    }
}
