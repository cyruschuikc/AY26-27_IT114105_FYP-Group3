package com.example.teambox_alpha;

import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.net.Uri;
import android.os.Bundle;
import android.text.TextUtils;
import android.view.LayoutInflater;
import android.view.View;
import android.widget.FrameLayout;
import android.widget.ImageButton;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;

import androidx.appcompat.app.AppCompatActivity;

import com.google.android.material.button.MaterialButton;

import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

public class ProjectDetailActivity extends AppCompatActivity {

    public static final String EXTRA_PROJECT_ID = "extra_project_id";
    public static final String EXTRA_PROJECT_NAME = "extra_project_name";
    public static final String EXTRA_PROJECT_DESC = "extra_project_desc";
    public static final String EXTRA_PROJECT_PERIOD = "extra_project_period";
    public static final String EXTRA_PROJECT_STATUS = "extra_project_status";
    public static final String EXTRA_PROJECT_PROGRESS = "extra_project_progress";
    public static final String EXTRA_TEAM_COUNT = "extra_team_count";
    public static final String EXTRA_MILESTONE_COUNT = "extra_milestone_count";
    public static final String EXTRA_TASK_COUNT = "extra_task_count";
    public static final String EXTRA_PORTAL_MODE = "extra_portal_mode"; // "student" | "teacher"

    private static final String PREF_PORTAL_MODE = "portal_mode";

    private enum DestinationType {
        MILESTONES,
        TASKS
    }

    private static class ProjectFileItem {
        final long id;
        final String name;
        final String meta;
        final String pathOrUrl;

        ProjectFileItem(long id, String name, String meta, String pathOrUrl) {
            this.id = id;
            this.name = name;
            this.meta = meta;
            this.pathOrUrl = pathOrUrl;
        }
    }

    private TeamBoxMetaDBhelper metaDbHelper;

    private TextView tvProjectDetailName;
    private TextView tvProjectDetailStatus;
    private TextView tvProjectDetailPeriod;
    private TextView tvProjectDetailProgressValue;
    private TextView tvProjectDetailDesc;
    private TextView tvProjectTeamCount;
    private TextView tvProjectMilestoneCount;
    private TextView tvProjectTaskCount;
    private TextView tvProjectFileCount;
    private TextView tvProjectFilesEmpty;
    private LinearLayout llProjectFilesContainer;
    private ProgressBar pbProjectDetailProgress;
    private FrameLayout flProjectLoadingOverlay;

    private int projectId = -1;
    private int currentUserId = -1;
    private int currentStudentId = -1;
    private int currentTwoFaEnabled = 1;
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private String currentAvatarUrl = "";
    private String currentPortalMode = "";

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_project_detail);

        if (getSupportActionBar() != null) {
            getSupportActionBar().hide();
        }

        metaDbHelper = new TeamBoxMetaDBhelper(this);
        initViews();
        loadIntentData();
        loadCountsFromDbIfAvailable();
        loadProjectFilesFromDb();
        setupListeners();
    }

    @Override
    protected void onResume() {
        super.onResume();
        loadCountsFromDbIfAvailable();
        loadProjectFilesFromDb();
    }

    private void initViews() {
        tvProjectDetailName = findViewById(R.id.tvProjectDetailName);
        tvProjectDetailStatus = findViewById(R.id.tvProjectDetailStatus);
        tvProjectDetailPeriod = findViewById(R.id.tvProjectDetailPeriod);
        tvProjectDetailProgressValue = findViewById(R.id.tvProjectDetailProgressValue);
        tvProjectDetailDesc = findViewById(R.id.tvProjectDetailDesc);
        tvProjectTeamCount = findViewById(R.id.tvProjectTeamCount);
        tvProjectMilestoneCount = findViewById(R.id.tvProjectMilestoneCount);
        tvProjectTaskCount = findViewById(R.id.tvProjectTaskCount);
        tvProjectFileCount = findViewById(R.id.tvProjectFileCount);
        tvProjectFilesEmpty = findViewById(R.id.tvProjectFilesEmpty);
        llProjectFilesContainer = findViewById(R.id.llProjectFilesContainer);
        pbProjectDetailProgress = findViewById(R.id.pbProjectDetailProgress);
        flProjectLoadingOverlay = findViewById(R.id.flProjectLoadingOverlay);
    }

    private void loadIntentData() {
        Intent intent = getIntent();
        if (intent == null) {
            return;
        }

        SharedPreferences prefs = getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE);

        projectId = intent.getIntExtra(EXTRA_PROJECT_ID, -1);
        currentUserId = intent.getIntExtra(LoginActivity.KEY_USER_ID, prefs.getInt(LoginActivity.KEY_USER_ID, -1));
        currentStudentId = intent.getIntExtra(VerifyActivity.EXTRA_STUDENT_ID, prefs.getInt(VerifyActivity.EXTRA_STUDENT_ID, -1));
        currentTwoFaEnabled = intent.getIntExtra(LoginActivity.KEY_TWO_FA_ENABLED, prefs.getInt(LoginActivity.KEY_TWO_FA_ENABLED, 1));

        currentUsername = intent.getStringExtra(LoginActivity.KEY_USER_USERNAME);
        if (TextUtils.isEmpty(currentUsername)) currentUsername = prefs.getString(LoginActivity.KEY_USER_USERNAME, "");

        currentEmail = intent.getStringExtra(LoginActivity.KEY_USER_EMAIL);
        if (TextUtils.isEmpty(currentEmail)) currentEmail = prefs.getString(LoginActivity.KEY_USER_EMAIL, "");

        currentRole = intent.getStringExtra(LoginActivity.KEY_USER_ROLE);
        if (TextUtils.isEmpty(currentRole)) currentRole = prefs.getString(LoginActivity.KEY_USER_ROLE, "");

        currentAvatarUrl = intent.getStringExtra(LoginActivity.KEY_USER_AVATAR_URL);
        if (TextUtils.isEmpty(currentAvatarUrl)) currentAvatarUrl = prefs.getString(LoginActivity.KEY_USER_AVATAR_URL, "");

        currentPortalMode = intent.getStringExtra(EXTRA_PORTAL_MODE);
        if (TextUtils.isEmpty(currentPortalMode)) {
            currentPortalMode = prefs.getString(PREF_PORTAL_MODE, "");
        }

        String name = intent.getStringExtra(EXTRA_PROJECT_NAME);
        String desc = intent.getStringExtra(EXTRA_PROJECT_DESC);
        String period = intent.getStringExtra(EXTRA_PROJECT_PERIOD);
        String status = intent.getStringExtra(EXTRA_PROJECT_STATUS);
        int progress = intent.getIntExtra(EXTRA_PROJECT_PROGRESS, 0);
        int teamCount = intent.getIntExtra(EXTRA_TEAM_COUNT, 0);
        int milestoneCount = intent.getIntExtra(EXTRA_MILESTONE_COUNT, 0);
        int taskCount = intent.getIntExtra(EXTRA_TASK_COUNT, 0);

        tvProjectDetailName.setText(!TextUtils.isEmpty(name) ? name : "Untitled Project");
        tvProjectDetailDesc.setText(!TextUtils.isEmpty(desc) ? desc : "No description provided.");
        tvProjectDetailPeriod.setText(!TextUtils.isEmpty(period) ? "Period: " + period : "Period: N/A");
        tvProjectDetailStatus.setText(!TextUtils.isEmpty(status) ? status : "Executing");

        int clampedProgress = Math.max(0, Math.min(100, progress));
        pbProjectDetailProgress.setProgress(clampedProgress);
        tvProjectDetailProgressValue.setText(clampedProgress + "%");

        tvProjectTeamCount.setText(String.valueOf(teamCount));
        tvProjectMilestoneCount.setText(String.valueOf(milestoneCount));
        tvProjectTaskCount.setText(String.valueOf(taskCount));
    }

    private void loadCountsFromDbIfAvailable() {
        if (projectId < 0 || metaDbHelper == null) return;

        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        int teams = queryCount(db, "SELECT COUNT(*) FROM \"groups\" WHERE project_id = ?", new String[]{String.valueOf(projectId)});
        int milestones = queryCount(db, "SELECT COUNT(*) FROM project_milestones WHERE project_id = ?", new String[]{String.valueOf(projectId)});
        int tasks = queryCount(db, "SELECT COUNT(*) FROM tasks WHERE project_id = ?", new String[]{String.valueOf(projectId)});

        tvProjectTeamCount.setText(String.valueOf(teams));
        tvProjectMilestoneCount.setText(String.valueOf(milestones));
        tvProjectTaskCount.setText(String.valueOf(tasks));
    }

    private int queryCount(SQLiteDatabase db, String sql, String[] args) {
        try (Cursor c = db.rawQuery(sql, args)) {
            if (c.moveToFirst()) {
                return c.getInt(0);
            }
        } catch (Exception ignored) {
        }
        return 0;
    }

    private void loadProjectFilesFromDb() {
        if (llProjectFilesContainer == null) return;
        llProjectFilesContainer.removeAllViews();

        if (projectId < 0 || metaDbHelper == null) {
            updateFilesEmptyState(0);
            return;
        }

        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        List<ProjectFileItem> files = queryProjectFiles(db, projectId);

        updateFilesEmptyState(files.size());
        LayoutInflater inflater = LayoutInflater.from(this);

        for (ProjectFileItem item : files) {
            View row = inflater.inflate(android.R.layout.simple_list_item_2, llProjectFilesContainer, false);
            TextView title = row.findViewById(android.R.id.text1);
            TextView subtitle = row.findViewById(android.R.id.text2);

            title.setText(item.name);
            title.setTextColor(0xFF111827);
            title.setTextSize(14f);

            subtitle.setText(TextUtils.isEmpty(item.meta) ? "Attached file" : item.meta);
            subtitle.setTextColor(0xFF6B7280);
            subtitle.setTextSize(12f);

            row.setOnClickListener(v -> onProjectFileClicked(item));
            llProjectFilesContainer.addView(row);
        }
    }

    private void updateFilesEmptyState(int count) {
        if (tvProjectFileCount != null) {
            tvProjectFileCount.setText(String.valueOf(count));
        }
        if (tvProjectFilesEmpty != null) {
            tvProjectFilesEmpty.setVisibility(count == 0 ? View.VISIBLE : View.GONE);
        }
    }

    private List<ProjectFileItem> queryProjectFiles(SQLiteDatabase db, int targetProjectId) {
        List<ProjectFileItem> result = new ArrayList<>();
        String[] args = new String[]{String.valueOf(targetProjectId)};

        try (Cursor c = db.rawQuery(
                "SELECT id, COALESCE(file_name, ''), COALESCE(file_type, ''), COALESCE(file_path, ''), " +
                        "COALESCE(version_label, ''), COALESCE(review_status, ''), COALESCE(file_size_kb, 0), COALESCE(uploaded_at, '') " +
                        "FROM files WHERE project_id = ? ORDER BY id DESC",
                args
        )) {
            while (c.moveToNext()) {
                long id = c.getLong(0);
                String name = c.getString(1);
                String type = c.getString(2);
                String path = c.getString(3);
                String ver = c.getString(4);
                String status = c.getString(5);
                int sizeKb = c.getInt(6);
                String time = c.getString(7);

                String displayName = !TextUtils.isEmpty(name) ? name : extractFileName(path);
                String meta = buildFileMeta(type, ver, sizeKb, status, time);
                result.add(new ProjectFileItem(id, displayName, meta, path));
            }
            if (!result.isEmpty()) return result;
        } catch (Exception e) {
            android.util.Log.w("ProjectDetail", "files query failed: " + e.getMessage());
        }

        try (Cursor c = db.rawQuery(
                "SELECT id, COALESCE(file_name, ''), COALESCE(file_type, ''), " +
                        "COALESCE(review_status, ''), COALESCE(file_size_kb, 0), COALESCE(uploaded_at, '') " +
                        "FROM project_files WHERE project_id = ? ORDER BY id DESC",
                args
        )) {
            while (c.moveToNext()) {
                long id = c.getLong(0);
                String name = c.getString(1);
                String type = c.getString(2);
                String status = c.getString(3);
                int sizeKb = c.getInt(4);
                String time = c.getString(5);

                String displayName = !TextUtils.isEmpty(name) ? name : "Unnamed File";
                String meta = buildFileMeta(type, "", sizeKb, status, time);
                result.add(new ProjectFileItem(id, displayName, meta, ""));
            }
        } catch (Exception e) {
            android.util.Log.w("ProjectDetail", "project_files query failed: " + e.getMessage());
        }

        return result;
    }

    private String extractFileName(String path) {
        if (TextUtils.isEmpty(path)) return "Unnamed File";
        int idx = Math.max(path.lastIndexOf('/'), path.lastIndexOf('\\'));
        return idx >= 0 ? path.substring(idx + 1) : path;
    }

    private String buildFileMeta(String type, String ver, int sizeKb, String status, String time) {
        List<String> parts = new ArrayList<>();
        if (!TextUtils.isEmpty(type)) parts.add(type);
        if (!TextUtils.isEmpty(ver)) parts.add(ver);
        if (sizeKb > 0) parts.add(sizeKb + " KB");
        if (!TextUtils.isEmpty(status)) parts.add(status);
        if (!TextUtils.isEmpty(time)) parts.add(time);
        return TextUtils.join(" · ", parts);
    }

    private void onProjectFileClicked(ProjectFileItem item) {
        if (TextUtils.isEmpty(item.pathOrUrl)) {
            Toast.makeText(this, item.name, Toast.LENGTH_SHORT).show();
            return;
        }
        try {
            Intent intent = new Intent(Intent.ACTION_VIEW);
            intent.setDataAndType(Uri.parse(item.pathOrUrl), "*/*");
            intent.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
            startActivity(intent);
        } catch (Exception e) {
            Toast.makeText(this, "Cannot open " + item.name, Toast.LENGTH_SHORT).show();
        }
    }

    private void setupListeners() {
        ImageButton btBack = findViewById(R.id.btBackProjectDetail);
        if (btBack != null) {
            btBack.setOnClickListener(v -> finish());
        }

        MaterialButton btnViewMilestones = findViewById(R.id.btnViewMilestones);
        if (btnViewMilestones != null) {
            btnViewMilestones.setOnClickListener(v -> openTargetByIdentity(DestinationType.MILESTONES));
        }

        MaterialButton btnViewTasks = findViewById(R.id.btnViewTasks);
        if (btnViewTasks != null) {
            btnViewTasks.setOnClickListener(v -> openTargetByIdentity(DestinationType.TASKS));
        }
    }

    private boolean isStudentPortalEffective() {
        String normalizedRole = currentRole == null
                ? ""
                : currentRole.trim().toLowerCase(Locale.ROOT).replace("-", "_").replace(" ", "_");

        if ("student".equals(normalizedRole)) {
            return true;
        }
        if ("teacher".equals(normalizedRole) || "lecturer".equals(normalizedRole) || "supervisor".equals(normalizedRole)) {
            return false;
        }

        String normalizedPortal = currentPortalMode == null
                ? ""
                : currentPortalMode.trim().toLowerCase(Locale.ROOT);
        if ("student".equals(normalizedPortal)) {
            return true;
        }
        if ("teacher".equals(normalizedPortal) || "admin".equals(normalizedPortal) || "root_admin".equals(normalizedPortal)) {
            return false;
        }

        return currentStudentId >= 0;
    }

    private Class<?> resolveTargetActivity(DestinationType destinationType) {
        boolean useStudent = isStudentPortalEffective();
        if (destinationType == DestinationType.MILESTONES) {
            return useStudent ? StuMilestonesActivity.class : TeacherMilestonesActivity.class;
        }
        return useStudent ? StuTasksActivity.class : TeacherTasksActivity.class;
    }

    private void openTargetByIdentity(DestinationType destinationType) {
        if (projectId < 0) {
            Toast.makeText(this, "Missing project ID", Toast.LENGTH_SHORT).show();
            return;
        }

        Class<?> targetActivity = resolveTargetActivity(destinationType);
        String effectivePortal = isStudentPortalEffective() ? "student" : "teacher";

        getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE)
                .edit()
                .putInt(StuHomeActivity.EXTRA_PROJECT_ID, projectId)
                .putString(PREF_PORTAL_MODE, effectivePortal)
                .apply();

        Intent intent = new Intent(ProjectDetailActivity.this, targetActivity);
        intent.putExtra(EXTRA_PROJECT_ID, projectId);
        intent.putExtra(StuHomeActivity.EXTRA_PROJECT_ID, projectId);
        intent.putExtra(EXTRA_PROJECT_NAME, tvProjectDetailName != null ? tvProjectDetailName.getText().toString() : "");
        intent.putExtra(EXTRA_PORTAL_MODE, effectivePortal);

        intent.putExtra(LoginActivity.KEY_USER_ID, currentUserId);
        intent.putExtra(LoginActivity.KEY_USER_USERNAME, currentUsername);
        intent.putExtra(LoginActivity.KEY_USER_EMAIL, currentEmail);
        intent.putExtra(LoginActivity.KEY_USER_ROLE, currentRole);
        intent.putExtra(LoginActivity.KEY_USER_AVATAR_URL, currentAvatarUrl);
        intent.putExtra(LoginActivity.KEY_TWO_FA_ENABLED, currentTwoFaEnabled);
        intent.putExtra(VerifyActivity.EXTRA_STUDENT_ID, currentStudentId);

        startActivity(intent);
    }

    private void setLoading(boolean isLoading) {
        if (flProjectLoadingOverlay != null) {
            flProjectLoadingOverlay.setVisibility(isLoading ? View.VISIBLE : View.GONE);
        }
    }
}
