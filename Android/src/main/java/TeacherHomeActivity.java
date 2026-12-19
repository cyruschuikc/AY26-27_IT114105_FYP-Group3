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
import android.widget.Button;
import android.widget.FrameLayout;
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

import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

public class TeacherHomeActivity extends AppCompatActivity {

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

    private TextView tvTchWelcome;
    private TextView tvTchDeptInfo;
    private FrameLayout flTchNotificationBtn;
    private TextView tvTchUnread;
    private Spinner spTchProjects;
    private TextView tvTchAvgProgress;
    private ProgressBar pbTchOverallProgress;
    private TextView tvTchProjectMeta;

    private TextView tvTchStatTeamsCount;
    private TextView tvTchStatOpenTasksCount;
    private TextView tvTchStatDoneTasksCount;
    private TextView tvTchStatPendingReviewCount;
    private TextView tvTchStatApprovedFilesCount;
    private TextView tvTchStatNeedsRevisionCount;

    private Button btTchProjects;
    private Button btTchTeams;
    private Button btTchFileReviews;
    private Button btTchMilestones;
    private Button btTchTasks;
    private Button btTchChat;
    private FloatingActionButton fabTchCreateProject;

    private final List<SupervisedProjectItem> projectList = new ArrayList<>();

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_teacher_home);

        View rootView = findViewById(R.id.flTchHomeRoot);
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
        initViews();
        setupActions();
        refreshDashboard(getIntent());
    }

    @Override
    protected void onNewIntent(@NonNull Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        refreshDashboard(intent);
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (metaDbHelper != null) {
            loadSessionExtras(getIntent());
            resolveTeacherIdIfNeeded();
            bindHeaderAndNotifications();
            loadSupervisedProjects();
            bindProjectStats(selectedProjectId);
        }
    }

    private void initViews() {
        tvTchWelcome = findViewById(R.id.tvTchWelcome);
        tvTchDeptInfo = findViewById(R.id.tvTchDeptInfo);
        flTchNotificationBtn = findViewById(R.id.flTchNotificationBtn);
        tvTchUnread = findViewById(R.id.tvTchUnread);
        spTchProjects = findViewById(R.id.spTchProjects);
        tvTchAvgProgress = findViewById(R.id.tvTchAvgProgress);
        pbTchOverallProgress = findViewById(R.id.pbTchOverallProgress);
        tvTchProjectMeta = findViewById(R.id.tvTchProjectMeta);

        tvTchStatTeamsCount = findViewById(R.id.tvTchStatTeamsCount);
        tvTchStatOpenTasksCount = findViewById(R.id.tvTchStatOpenTasksCount);
        tvTchStatDoneTasksCount = findViewById(R.id.tvTchStatDoneTasksCount);
        tvTchStatPendingReviewCount = findViewById(R.id.tvTchStatPendingReviewCount);
        tvTchStatApprovedFilesCount = findViewById(R.id.tvTchStatApprovedFilesCount);
        tvTchStatNeedsRevisionCount = findViewById(R.id.tvTchStatNeedsRevisionCount);

        btTchProjects = findViewById(R.id.btTchProjects);
        btTchTeams = findViewById(R.id.btTchTeams);
        btTchFileReviews = findViewById(R.id.btTchFileReviews);
        btTchMilestones = findViewById(R.id.btTchMilestones);
        btTchTasks = findViewById(R.id.btTchTasks);
        btTchChat = findViewById(R.id.btTchChat);
        fabTchCreateProject = findViewById(R.id.fabTchCreateProject);

        if (spTchProjects != null) {
            spTchProjects.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
                @Override
                public void onItemSelected(AdapterView<?> parent, View view, int position, long id) {
                    if (position >= 0 && position < projectList.size()) {
                        SupervisedProjectItem chosen = projectList.get(position);
                        selectedProjectId = chosen.id;
                        getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE)
                                .edit()
                                .putInt(StuHomeActivity.EXTRA_PROJECT_ID, selectedProjectId)
                                .apply();
                        bindProjectSummary(chosen);
                    }
                }

                @Override
                public void onNothingSelected(AdapterView<?> parent) {
                }
            });
        }
    }

    private void setupActions() {
        if (flTchNotificationBtn != null) {
            flTchNotificationBtn.setOnClickListener(v -> showLatestNotification());
        }
        if (btTchProjects != null) {
            btTchProjects.setOnClickListener(v -> openModule(TeacherProjectsActivity.class));
        }
        if (fabTchCreateProject != null) {
            fabTchCreateProject.setOnClickListener(v -> {
                Intent intent = buildModuleIntent(TeacherProjectsActivity.class);
                intent.putExtra(TeacherProjectsActivity.EXTRA_OPEN_CREATE_DIALOG, true);
                startActivity(intent);
            });
        }
        if (btTchTeams != null) {
            btTchTeams.setOnClickListener(v -> openModule(TeacherTeamsActivity.class));
        }
        if (btTchFileReviews != null) {
            btTchFileReviews.setOnClickListener(v -> openModule(TeacherFilesActivity.class));
        }
        if (btTchMilestones != null) {
            btTchMilestones.setOnClickListener(v -> openModule(TeacherMilestonesActivity.class));
        }
        if (btTchTasks != null) {
            btTchTasks.setOnClickListener(v -> openModule(TeacherTasksActivity.class));
        }
        if (btTchChat != null) {
            btTchChat.setOnClickListener(v -> openModule(GroupChactActivity.class));
        }
    }

    private Intent buildModuleIntent(Class<?> targetClass) {
        Intent intent = new Intent(TeacherHomeActivity.this, targetClass);
        intent.putExtra(LoginActivity.KEY_USER_ID, currentUserId);
        intent.putExtra(LoginActivity.KEY_USER_USERNAME, currentUsername);
        intent.putExtra(LoginActivity.KEY_USER_EMAIL, currentEmail);
        intent.putExtra(LoginActivity.KEY_USER_ROLE, currentRole);
        intent.putExtra(LoginActivity.KEY_USER_AVATAR_URL, currentAvatarUrl);
        intent.putExtra(LoginActivity.KEY_TWO_FA_ENABLED, currentTwoFaEnabled);
        intent.putExtra(LoginActivity.EXTRA_IS_ROOT_MODE, isRootMode);
        intent.putExtra(LoginActivity.EXTRA_ROOT_TARGET_PORTAL, rootTargetPortal);
        intent.putExtra(VerifyActivity.EXTRA_TEACHER_ID, currentTeacherId);
        intent.putExtra(StuHomeActivity.EXTRA_PROJECT_ID, selectedProjectId);
        return intent;
    }

    private void openModule(Class<?> targetClass) {
        startActivity(buildModuleIntent(targetClass));
    }

    private void refreshDashboard(Intent intent) {
        loadSessionExtras(intent);
        resolveTeacherIdIfNeeded();
        bindHeaderAndNotifications();
        loadSupervisedProjects();
        bindProjectStats(selectedProjectId);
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
            currentTeacherId = -1;
            return;
        }
        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        try (Cursor c = db.rawQuery(
                "SELECT id, department FROM teachers WHERE user_id = ? LIMIT 1",
                new String[]{String.valueOf(currentUserId)}
        )) {
            if (c.moveToFirst()) {
                currentTeacherId = c.getInt(c.getColumnIndexOrThrow("id"));
                if (tvTchDeptInfo != null) {
                    String dept = c.getString(c.getColumnIndexOrThrow("department"));
                    tvTchDeptInfo.setText((!TextUtils.isEmpty(dept) ? dept : "Supervisor") + (isRootMode ? " · ROOT MODE" : ""));
                }
            } else if (isRootMode && tvTchDeptInfo != null) {
                tvTchDeptInfo.setText("Information Technology · ROOT MODE");
            }
        } catch (Exception ignored) {
        }
    }

    private void bindHeaderAndNotifications() {
        if (tvTchWelcome != null) {
            String name = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
            tvTchWelcome.setText("Welcome back, " + name + (isRootMode ? " [ROOT]" : ""));
        }
        if (tvTchUnread != null && metaDbHelper != null) {
            int unread = currentUserId >= 0 ? metaDbHelper.getUnreadNotificationCount(currentUserId) : 0;
            tvTchUnread.setText(String.valueOf(unread));
            tvTchUnread.setVisibility(unread > 0 ? View.VISIBLE : View.GONE);
        }
    }

    private void showLatestNotification() {
        if (currentUserId < 0 || metaDbHelper == null) {
            Toast.makeText(this, "No new notifications", Toast.LENGTH_SHORT).show();
            return;
        }
        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        try (Cursor c = db.rawQuery(
                "SELECT title, body FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY id DESC LIMIT 1",
                new String[]{String.valueOf(currentUserId)}
        )) {
            if (c.moveToFirst()) {
                Toast.makeText(this, c.getString(0) + ": " + c.getString(1), Toast.LENGTH_LONG).show();
                return;
            }
        } catch (Exception ignored) {
        }
        Toast.makeText(this, "No new notifications", Toast.LENGTH_SHORT).show();
    }

    private void loadSupervisedProjects() {
        projectList.clear();
        if (metaDbHelper == null) return;

        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        String sql;
        String[] args;
        if (currentTeacherId >= 0 && !isRootMode) {
            sql = "SELECT p.id, p.name, COALESCE(p.progress, 0) AS progress, COALESCE(p.status, 'Executing') AS status, " +
                    "COALESCE(cl.class_code, '') AS class_code " +
                    "FROM projects p LEFT JOIN classes cl ON cl.id = p.class_id " +
                    "WHERE p.supervisor_id = ? ORDER BY p.id ASC";
            args = new String[]{String.valueOf(currentTeacherId)};
        } else {
            sql = "SELECT p.id, p.name, COALESCE(p.progress, 0) AS progress, COALESCE(p.status, 'Executing') AS status, " +
                    "COALESCE(cl.class_code, '') AS class_code " +
                    "FROM projects p LEFT JOIN classes cl ON cl.id = p.class_id ORDER BY p.id ASC";
            args = null;
        }

        try (Cursor c = db.rawQuery(sql, args)) {
            while (c.moveToNext()) {
                projectList.add(new SupervisedProjectItem(
                        c.getInt(c.getColumnIndexOrThrow("id")),
                        c.getString(c.getColumnIndexOrThrow("name")),
                        c.getInt(c.getColumnIndexOrThrow("progress")),
                        c.getString(c.getColumnIndexOrThrow("status")),
                        c.getString(c.getColumnIndexOrThrow("class_code"))
                ));
            }
        } catch (Exception ignored) {
        }

        int targetIndex = 0;
        if (!projectList.isEmpty() && selectedProjectId >= 0) {
            for (int i = 0; i < projectList.size(); i++) {
                if (projectList.get(i).id == selectedProjectId) {
                    targetIndex = i;
                    break;
                }
            }
        }

        if (spTchProjects != null) {
            List<String> titles = new ArrayList<>();
            for (SupervisedProjectItem item : projectList) {
                titles.add(item.name);
            }
            if (titles.isEmpty()) {
                titles.add("No Supervised Projects");
            }
            ArrayAdapter<String> adapter = new ArrayAdapter<>(
                    this, android.R.layout.simple_spinner_item, titles
            );
            adapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
            spTchProjects.setAdapter(adapter);
            if (!projectList.isEmpty()) {
                spTchProjects.setSelection(targetIndex, false);
            }
        }

        if (!projectList.isEmpty()) {
            bindProjectSummary(projectList.get(targetIndex));
        } else {
            selectedProjectId = -1;
            if (tvTchAvgProgress != null) tvTchAvgProgress.setText("0.00%");
            if (pbTchOverallProgress != null) pbTchOverallProgress.setProgress(0);
            if (tvTchProjectMeta != null) tvTchProjectMeta.setText("No projects assigned");
        }
    }

    private void bindProjectSummary(SupervisedProjectItem item) {
        selectedProjectId = item.id;
        if (tvTchAvgProgress != null) {
            tvTchAvgProgress.setText(String.format(Locale.getDefault(), "%.2f%%", (double) item.progress));
        }
        if (pbTchOverallProgress != null) {
            pbTchOverallProgress.setProgress(item.progress);
        }
        if (tvTchProjectMeta != null) {
            String cls = !TextUtils.isEmpty(item.classCode) ? "Class: " + item.classCode + " · " : "";
            tvTchProjectMeta.setText(cls + "Status: " + item.status);
        }
        bindProjectStats(selectedProjectId);
    }

    private void bindProjectStats(int projectId) {
        int teams = 0;
        int openTasks = 0;
        int doneTasks = 0;
        int pendingReviews = 0;
        int approvedFiles = 0;
        int needsRevision = 0;

        if (projectId >= 0 && metaDbHelper != null) {
            SQLiteDatabase db = metaDbHelper.getReadableDatabase();

            try (Cursor c = db.rawQuery(
                    "SELECT COUNT(*) FROM \"groups\" WHERE project_id = ?",
                    new String[]{String.valueOf(projectId)}
            )) {
                if (c.moveToFirst()) teams = c.getInt(0);
            } catch (Exception ignored) {
            }

            try (Cursor c = db.rawQuery(
                    "SELECT status, COUNT(*) FROM tasks WHERE project_id = ? GROUP BY status",
                    new String[]{String.valueOf(projectId)}
            )) {
                while (c.moveToNext()) {
                    String st = c.getString(0);
                    int cnt = c.getInt(1);
                    if ("Completed".equalsIgnoreCase(st)) {
                        doneTasks += cnt;
                    } else {
                        openTasks += cnt;
                    }
                }
            } catch (Exception ignored) {
            }

            try (Cursor c = db.rawQuery(
                    "SELECT review_status, COUNT(*) FROM files WHERE project_id = ? GROUP BY review_status",
                    new String[]{String.valueOf(projectId)}
            )) {
                while (c.moveToNext()) {
                    String rs = c.getString(0);
                    int cnt = c.getInt(1);
                    if ("Pending Review".equalsIgnoreCase(rs)) {
                        pendingReviews += cnt;
                    } else if ("Approved".equalsIgnoreCase(rs)) {
                        approvedFiles += cnt;
                    } else if ("Needs Revision".equalsIgnoreCase(rs)) {
                        needsRevision += cnt;
                    }
                }
            } catch (Exception ignored) {
            }
        }

        if (tvTchStatTeamsCount != null) tvTchStatTeamsCount.setText(String.valueOf(teams));
        if (tvTchStatOpenTasksCount != null) tvTchStatOpenTasksCount.setText(String.valueOf(openTasks));
        if (tvTchStatDoneTasksCount != null) tvTchStatDoneTasksCount.setText(String.valueOf(doneTasks));
        if (tvTchStatPendingReviewCount != null) tvTchStatPendingReviewCount.setText(String.valueOf(pendingReviews));
        if (tvTchStatApprovedFilesCount != null) tvTchStatApprovedFilesCount.setText(String.valueOf(approvedFiles));
        if (tvTchStatNeedsRevisionCount != null) tvTchStatNeedsRevisionCount.setText(String.valueOf(needsRevision));
    }

    private static class SupervisedProjectItem {
        final int id;
        final String name;
        final int progress;
        final String status;
        final String classCode;

        SupervisedProjectItem(int id, String name, int progress, String status, String classCode) {
            this.id = id;
            this.name = name;
            this.progress = Math.max(0, Math.min(100, progress));
            this.status = status;
            this.classCode = classCode;
        }
    }
}
