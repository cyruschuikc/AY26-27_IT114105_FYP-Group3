package com.example.teambox_alpha;

import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.graphics.Color;
import android.graphics.drawable.GradientDrawable;
import android.os.Bundle;
import android.text.TextUtils;
import android.util.Log;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.AdapterView;
import android.widget.ArrayAdapter;
import android.widget.BaseAdapter;
import android.widget.Button;
import android.widget.ListView;
import android.widget.ProgressBar;
import android.widget.Spinner;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.activity.result.ActivityResultLauncher;
import androidx.activity.result.contract.ActivityResultContracts;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

public class StuMilestonesActivity extends AppCompatActivity {

    private static final String TAG = "MS_FLOW";

    private TeamBoxMetaDBhelper METAdbHelper;

    private int currentUserId = -1;
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private String currentAvatarUrl = "";
    private int currentTwoFaEnabled = 1;
    private int currentStudentId = -1;
    private int selectedProjectId = -1;
    private int selectedGroupId = -1;

    private Spinner spProjects2;
    private TextView tvProjectPeriod;
    private ProgressBar pbOverall;
    private TextView tvOverallProgress;
    private ListView lvStudentMilestones;
    private TextView tvMilestonesCountSummary;
    private Button btRefresh;

    private final List<ProjectItem> projectList = new ArrayList<>();
    private final List<MilestoneItem> milestoneList = new ArrayList<>();
    private MilestoneAdapter milestoneAdapter;
    private boolean isBindingProjects = false;

    private final ActivityResultLauncher<Intent> milestoneDetailLauncher =
            registerForActivityResult(new ActivityResultContracts.StartActivityForResult(), result -> {
                Log.d(TAG, "Returned from MilestoneDetailActivity, resultCode=" + result.getResultCode());
                if (result.getResultCode() == RESULT_OK) {
                    reloadAllMilestoneData();
                }
            });

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_stu_milestones);

        View rootView = findViewById(R.id.flStuMilestones);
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

        if (getSupportActionBar() != null) {
            getSupportActionBar().hide();
        }

        METAdbHelper = new TeamBoxMetaDBhelper(this);
        initViews();
        syncSessionAndContext(getIntent());
    }

    @Override
    protected void onNewIntent(@NonNull Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        syncSessionAndContext(intent);
    }

    private void reloadAllMilestoneData() {
        resolveStudentIdByUserId(currentUserId);
        loadStudentProjects();
        loadMilestonesForProject(selectedProjectId);
    }

    private void initViews() {
        spProjects2 = findViewById(R.id.spProjects2);
        tvProjectPeriod = findViewById(R.id.tvProjectPeriod);
        pbOverall = findViewById(R.id.pbOverall);
        tvOverallProgress = findViewById(R.id.tvOverallProgress);
        lvStudentMilestones = findViewById(R.id.lv_student_milestones);
        tvMilestonesCountSummary = findViewById(R.id.tvMilestonesCountSummary);
        btRefresh = findViewById(R.id.btRefresh);

        milestoneAdapter = new MilestoneAdapter();
        if (lvStudentMilestones != null) {
            lvStudentMilestones.setAdapter(milestoneAdapter);
            lvStudentMilestones.setOnItemClickListener((parent, view, position, id) -> {
                if (position >= 0 && position < milestoneList.size()) {
                    openMilestoneDetail(milestoneList.get(position));
                }
            });
        }

        if (spProjects2 != null) {
            spProjects2.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
                @Override
                public void onItemSelected(AdapterView<?> parent, View view, int position, long id) {
                    if (isBindingProjects) return;
                    if (position >= 0 && position < projectList.size()) {
                        bindProjectHeader(projectList.get(position));
                        loadMilestonesForProject(selectedProjectId);
                    }
                }

                @Override
                public void onNothingSelected(AdapterView<?> parent) {
                    // Keep current selection
                }
            });
        }

        if (btRefresh != null) {
            btRefresh.setOnClickListener(v -> {
                reloadAllMilestoneData();
                Toast.makeText(StuMilestonesActivity.this, "Milestones synced", Toast.LENGTH_SHORT).show();
            });
        }
    }

    private int resolveGroupIdForProject(int projectId) {
        if (projectId < 0 || METAdbHelper == null) return -1;
        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        String sql;
        String[] args;
        if (currentStudentId >= 0) {
            sql = "SELECT g.id FROM \"groups\" g " +
                    "INNER JOIN group_members gm ON gm.group_id = g.id " +
                    "WHERE g.project_id = ? AND gm.student_id = ? " +
                    "ORDER BY g.id ASC LIMIT 1";
            args = new String[]{String.valueOf(projectId), String.valueOf(currentStudentId)};
        } else {
            sql = "SELECT id FROM \"groups\" WHERE project_id = ? ORDER BY id ASC LIMIT 1";
            args = new String[]{String.valueOf(projectId)};
        }
        try (Cursor cursor = db.rawQuery(sql, args)) {
            if (cursor.moveToFirst()) {
                return cursor.getInt(0);
            }
        } catch (Exception ignored) {
            // Ignore if groups table differs
        }
        return -1;
    }

    private void openMilestoneDetail(MilestoneItem item) {
        if (item == null) return;
        int effectiveProjectId = selectedProjectId;
        int effectiveGroupId = selectedGroupId > 0 ? selectedGroupId : resolveGroupIdForProject(effectiveProjectId);

        Log.d(TAG, "Opening MilestoneDetailActivity: milestoneId=" + item.id
                + ", projectId=" + effectiveProjectId
                + ", groupId=" + effectiveGroupId);

        try {
            Intent intent = new Intent(StuMilestonesActivity.this, MilestoneDetailActivity.class);
            intent.putExtra(MilestoneDetailActivity.EXTRA_MILESTONE_ID, item.id);
            intent.putExtra(MilestoneDetailActivity.EXTRA_PROJECT_ID, effectiveProjectId);
            intent.putExtra(MilestoneDetailActivity.EXTRA_GROUP_ID, effectiveGroupId);
            intent.putExtra(MilestoneDetailActivity.EXTRA_MILESTONE_TITLE, item.title);
            intent.putExtra(MilestoneDetailActivity.EXTRA_MILESTONE_DESC, item.description);
            intent.putExtra(MilestoneDetailActivity.EXTRA_MILESTONE_DUE_DATE, item.dueDate);
            intent.putExtra(MilestoneDetailActivity.EXTRA_MILESTONE_PCT, item.completionPct);
            intent.putExtra(MilestoneDetailActivity.EXTRA_MILESTONE_STATUS, item.status);
            intent.putExtra(MilestoneDetailActivity.EXTRA_MILESTONE_SORT_ORDER, item.sortOrder);
            milestoneDetailLauncher.launch(intent);
        } catch (Exception e) {
            Log.e(TAG, "Failed to open MilestoneDetailActivity", e);
            Toast.makeText(this, "Cannot open detail: " + e.getMessage(), Toast.LENGTH_LONG).show();
        }
    }

    private void syncSessionAndContext(Intent intent) {
        loadSessionData(intent);
        reloadAllMilestoneData();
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
        currentTwoFaEnabled = intent.getIntExtra(
                LoginActivity.KEY_TWO_FA_ENABLED,
                prefs.getInt(LoginActivity.KEY_TWO_FA_ENABLED, 1)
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

        if (intent.hasExtra(StuHomeActivity.EXTRA_PROJECT_ID)) {
            selectedProjectId = intent.getIntExtra(StuHomeActivity.EXTRA_PROJECT_ID, -1);
        }
    }

    private void resolveStudentIdByUserId(int userId) {
        if (userId < 0 || METAdbHelper == null) {
            currentStudentId = -1;
            return;
        }
        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        String sql = "SELECT id FROM students WHERE user_id = ? LIMIT 1";
        try (Cursor cursor = db.rawQuery(sql, new String[]{String.valueOf(userId)})) {
            if (cursor.moveToFirst()) {
                currentStudentId = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
            } else {
                currentStudentId = -1;
            }
        } catch (Exception ignored) {
            // Keep existing currentStudentId if table/column differs
        }
    }

    private void loadStudentProjects() {
        projectList.clear();
        if (METAdbHelper == null) return;

        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        String sql;
        String[] args;

        if (currentStudentId >= 0) {
            sql = "SELECT DISTINCT p.id, p.name, COALESCE(p.progress, 0) AS progress, p.status, " +
                    "COALESCE(c.semester, '') AS semester " +
                    "FROM group_members gm " +
                    "INNER JOIN \"groups\" g ON g.id = gm.group_id " +
                    "INNER JOIN projects p ON p.id = g.project_id " +
                    "LEFT JOIN courses c ON c.id = p.course_id " +
                    "WHERE gm.student_id = ? " +
                    "ORDER BY p.id ASC";
            args = new String[]{String.valueOf(currentStudentId)};
        } else {
            sql = "SELECT p.id, p.name, COALESCE(p.progress, 0) AS progress, p.status, " +
                    "COALESCE(c.semester, '') AS semester " +
                    "FROM projects p LEFT JOIN courses c ON c.id = p.course_id ORDER BY p.id ASC";
            args = null;
        }

        try (Cursor cursor = db.rawQuery(sql, args)) {
            while (cursor.moveToNext()) {
                int id = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
                String name = cursor.getString(cursor.getColumnIndexOrThrow("name"));
                int progress = cursor.getInt(cursor.getColumnIndexOrThrow("progress"));
                String status = cursor.getString(cursor.getColumnIndexOrThrow("status"));
                String semester = cursor.getString(cursor.getColumnIndexOrThrow("semester"));
                projectList.add(new ProjectItem(id, name, progress, status, semester));
            }
        } catch (Exception ignored) {
            // Keep projectList safe if schema differs
        }

        List<String> names = new ArrayList<>();
        int selectedIndex = 0;
        for (int i = 0; i < projectList.size(); i++) {
            ProjectItem item = projectList.get(i);
            names.add(item.name);
            if (item.id == selectedProjectId) {
                selectedIndex = i;
            }
        }
        if (names.isEmpty()) {
            names.add("No Projects");
        }

        if (spProjects2 != null) {
            isBindingProjects = true;
            ArrayAdapter<String> adapter = new ArrayAdapter<>(
                    this,
                    android.R.layout.simple_spinner_item,
                    names
            );
            adapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
            spProjects2.setAdapter(adapter);
            spProjects2.setSelection(selectedIndex);
            isBindingProjects = false;
        }

        if (!projectList.isEmpty()) {
            bindProjectHeader(projectList.get(selectedIndex));
        } else {
            selectedProjectId = -1;
            selectedGroupId = -1;
            if (tvProjectPeriod != null) tvProjectPeriod.setText("Period: N/A");
            if (pbOverall != null) pbOverall.setProgress(0);
            if (tvOverallProgress != null) tvOverallProgress.setText("0.00%");
        }
    }

    private void bindProjectHeader(ProjectItem project) {
        selectedProjectId = project.id;
        selectedGroupId = resolveGroupIdForProject(selectedProjectId);
        if (tvProjectPeriod != null) {
            String periodText = !TextUtils.isEmpty(project.semester)
                    ? "Period: " + project.semester + " · " + project.status
                    : "Period: " + (!TextUtils.isEmpty(project.status) ? project.status : "N/A");
            tvProjectPeriod.setText(periodText);
        }
        if (pbOverall != null) {
            pbOverall.setProgress(Math.max(0, Math.min(100, project.progress)));
        }
        if (tvOverallProgress != null) {
            tvOverallProgress.setText(String.format(Locale.getDefault(), "%.2f%%", (double) project.progress));
        }
    }

    private void loadMilestonesForProject(int projectId) {
        milestoneList.clear();
        int completedCount = 0;

        if (projectId >= 0 && METAdbHelper != null) {
            SQLiteDatabase db = METAdbHelper.getReadableDatabase();
            String sql = "SELECT id, title, description, status, due_date, completion_pct, sort_order " +
                    "FROM project_milestones " +
                    "WHERE project_id = ? " +
                    "ORDER BY sort_order ASC, id ASC";
            try (Cursor cursor = db.rawQuery(sql, new String[]{String.valueOf(projectId)})) {
                while (cursor.moveToNext()) {
                    int id = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
                    String title = cursor.getString(cursor.getColumnIndexOrThrow("title"));
                    String desc = cursor.getString(cursor.getColumnIndexOrThrow("description"));
                    String status = cursor.getString(cursor.getColumnIndexOrThrow("status"));
                    String dueDate = cursor.getString(cursor.getColumnIndexOrThrow("due_date"));
                    int completionPct = cursor.getInt(cursor.getColumnIndexOrThrow("completion_pct"));
                    int sortOrder = cursor.getInt(cursor.getColumnIndexOrThrow("sort_order"));
                    if ("Completed".equalsIgnoreCase(status)) {
                        completedCount++;
                    }
                    milestoneList.add(new MilestoneItem(id, title, desc, status, dueDate, completionPct, sortOrder));
                }
            } catch (Exception e) {
                Toast.makeText(this, "Load milestones error: " + e.getMessage(), Toast.LENGTH_SHORT).show();
            }
        }

        if (milestoneAdapter != null) {
            milestoneAdapter.notifyDataSetChanged();
        }

        if (tvMilestonesCountSummary != null) {
            tvMilestonesCountSummary.setText(
                    String.format(Locale.getDefault(), "Completed: %d / %d Milestones", completedCount, milestoneList.size())
            );
        }
    }

    protected void navigateBackToHome() {
        Intent intent = new Intent(StuMilestonesActivity.this, StuHomeActivity.class);
        intent.putExtra(LoginActivity.KEY_USER_ID, currentUserId);
        intent.putExtra(LoginActivity.KEY_USER_USERNAME, currentUsername);
        intent.putExtra(LoginActivity.KEY_USER_EMAIL, currentEmail);
        intent.putExtra(LoginActivity.KEY_USER_ROLE, currentRole);
        intent.putExtra(LoginActivity.KEY_USER_AVATAR_URL, currentAvatarUrl);
        intent.putExtra(LoginActivity.KEY_TWO_FA_ENABLED, currentTwoFaEnabled);
        intent.putExtra(VerifyActivity.EXTRA_STUDENT_ID, currentStudentId);
        intent.putExtra(StuHomeActivity.EXTRA_PROJECT_ID, selectedProjectId);
        intent.addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP);
        startActivity(intent);
        finish();
    }

    private static class ProjectItem {
        final int id;
        final String name;
        final int progress;
        final String status;
        final String semester;

        ProjectItem(int id, String name, int progress, String status, String semester) {
            this.id = id;
            this.name = name;
            this.progress = progress;
            this.status = status;
            this.semester = semester;
        }
    }

    private static class MilestoneItem {
        final int id;
        final String title;
        final String description;
        final String status;
        final String dueDate;
        final int completionPct;
        final int sortOrder;

        MilestoneItem(int id, String title, String description, String status, String dueDate, int completionPct, int sortOrder) {
            this.id = id;
            this.title = title;
            this.description = description;
            this.status = status;
            this.dueDate = dueDate;
            this.completionPct = completionPct;
            this.sortOrder = sortOrder;
        }
    }

    private class MilestoneAdapter extends BaseAdapter {
        @Override
        public int getCount() {
            return milestoneList.size();
        }

        @Override
        public Object getItem(int position) {
            return milestoneList.get(position);
        }

        @Override
        public long getItemId(int position) {
            return milestoneList.get(position).id;
        }

        @Override
        public View getView(int position, View convertView, ViewGroup parent) {
            View row = convertView;
            if (row == null) {
                row = LayoutInflater.from(StuMilestonesActivity.this)
                        .inflate(R.layout.item_student_milestone, parent, false);
            }

            MilestoneItem item = milestoneList.get(position);

            View vStatusIndicator = row.findViewById(R.id.view_status_indicator);
            TextView tvName = row.findViewById(R.id.tv_milestone_name);
            TextView tvStatus = row.findViewById(R.id.tv_milestone_status);
            TextView tvDates = row.findViewById(R.id.tv_milestone_dates);
            ProgressBar pbMilestone = row.findViewById(R.id.pb_milestone_progress);
            TextView tvProgressText = row.findViewById(R.id.tv_milestone_progress_text);

            String safeTitle = !TextUtils.isEmpty(item.title)
                    ? item.title
                    : "Phase " + item.sortOrder + ": Milestone #" + item.id;
            String safeStatus = !TextUtils.isEmpty(item.status) ? item.status : "Pending";
            int clampedPct = Math.max(0, Math.min(100, item.completionPct));

            int accentColor;
            int badgeBgColor;
            int badgeTextColor;

            if ("Completed".equalsIgnoreCase(safeStatus)) {
                accentColor = Color.parseColor("#16A34A");
                badgeBgColor = Color.parseColor("#DCFCE7");
                badgeTextColor = Color.parseColor("#15803D");
            } else if ("In Progress".equalsIgnoreCase(safeStatus)) {
                accentColor = Color.parseColor("#004C99");
                badgeBgColor = Color.parseColor("#E0F2FE");
                badgeTextColor = Color.parseColor("#0369A1");
            } else if ("Overdue".equalsIgnoreCase(safeStatus)) {
                accentColor = Color.parseColor("#DC2626");
                badgeBgColor = Color.parseColor("#FEE2E2");
                badgeTextColor = Color.parseColor("#B91C1C");
            } else {
                accentColor = Color.parseColor("#64748B");
                badgeBgColor = Color.parseColor("#F1F5F9");
                badgeTextColor = Color.parseColor("#475569");
            }

            if (vStatusIndicator != null) {
                vStatusIndicator.setBackgroundColor(accentColor);
            }
            if (tvName != null) {
                tvName.setText(safeTitle);
            }
            if (tvStatus != null) {
                tvStatus.setText(safeStatus);
                tvStatus.setTextColor(badgeTextColor);
                GradientDrawable badgeBg = new GradientDrawable();
                badgeBg.setColor(badgeBgColor);
                badgeBg.setCornerRadius(16f);
                tvStatus.setBackground(badgeBg);
            }
            if (tvDates != null) {
                String dateStr = !TextUtils.isEmpty(item.dueDate)
                        ? "Due: " + item.dueDate
                        : "Due: N/A";
                if (!TextUtils.isEmpty(item.description)) {
                    dateStr += " · " + item.description;
                }
                tvDates.setText(dateStr);
            }
            if (pbMilestone != null) {
                pbMilestone.setProgress(clampedPct);
                pbMilestone.setProgressTintList(android.content.res.ColorStateList.valueOf(accentColor));
            }
            if (tvProgressText != null) {
                tvProgressText.setText(String.format(Locale.getDefault(), "%.2f%%", (double) clampedPct));
            }

            // 雙重保險：直接綁定卡片點擊，避免 ListView.onItemClick 被攔截
            row.setOnClickListener(v -> openMilestoneDetail(item));

            return row;
        }
    }
}
