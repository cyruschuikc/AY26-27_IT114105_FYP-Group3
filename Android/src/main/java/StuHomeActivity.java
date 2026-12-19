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
import android.widget.FrameLayout;
import android.widget.LinearLayout;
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

import com.google.android.material.card.MaterialCardView;

import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

public class StuHomeActivity extends AppCompatActivity {

    public static final String EXTRA_PROJECT_ID = "project_id";

    private TeamBoxMetaDBhelper METAdbHelper;
    private int currentUserId = -1;
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private String currentAvatarUrl = "";
    private int currentTwoFaEnabled = 1;
    private boolean isRootMode = false;
    private String rootTargetPortal = LoginActivity.PORTAL_STUDENT;
    private int currentStudentId = -1;
    private int selectedProjectId = -1;

    private TextView tvWellBack;
    private FrameLayout flNotificationBtn;
    private FrameLayout flCalendarBtn;
    private FrameLayout flProfileBtn;
    private TextView tvUnread;
    private Spinner spProjects;
    private TextView tvProgress;
    private ProgressBar pbProgress;
    private TextView tvPeriod;

    private MaterialCardView cvUnifiedDashboardBoard;

    private FrameLayout flNavDropdownHeader;
    private LinearLayout llNavDropdownBody;
    private TextView tvNavDropdownArrow;
    private boolean isNavDropdownExpanded = true;

    private TextView tvStatTodoCount;
    private TextView tvStatInProgressCount;
    private TextView tvStatCompletedCount;
    private TextView tvStatPendingReviewsCount;
    private TextView tvStatReviewedCount;
    private TextView tvStatDraftFileCount;

    private View btTask;
    private View btChat;
    private View btFiles;
    private View btMilestones;
    private View btProjects;
    private View btTeams;
    private View btAssessment;
    private View btMyQuiz;
    private View btMyClassroom;
    private View btLogout;

    private final List<ProjectSummary> projectList = new ArrayList<>();

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_stu_home);

        View rootView = findViewById(R.id.FrameLayout);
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

        METAdbHelper = new TeamBoxMetaDBhelper(this);
        initViews();
        setupDropdownNavigationBoard();
        setupQuickActions();
        refreshSessionAndDashboard(getIntent());
    }

    @Override
    protected void onNewIntent(@NonNull Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        refreshSessionAndDashboard(intent);
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (METAdbHelper != null) {
            resolveStudentIdByUserId(currentUserId);
            bindUnreadNotifications();
            loadStudentProjects();
            bindDashboardStats(selectedProjectId);
        }
    }

    private void initViews() {
        tvWellBack = findViewById(R.id.tvWellBack);
        flNotificationBtn = findViewById(R.id.flNotificationBtn);
        tvUnread = findViewById(R.id.tvUnread);
        spProjects = findViewById(R.id.spProjects);
        tvProgress = findViewById(R.id.tvProgress);
        pbProgress = findViewById(R.id.pbProgress);
        tvPeriod = findViewById(R.id.tvPeriod);

        cvUnifiedDashboardBoard = findViewById(R.id.cvUnifiedDashboardBoard);

        flNavDropdownHeader = findViewById(R.id.flNavDropdownHeader);
        llNavDropdownBody = findViewById(R.id.llNavDropdownBody);
        tvNavDropdownArrow = findViewById(R.id.tvNavDropdownArrow);

        tvStatTodoCount = findViewById(R.id.tvStatTodoCount);
        tvStatInProgressCount = findViewById(R.id.tvStatInProgressCount);
        tvStatCompletedCount = findViewById(R.id.tvStatCompletedCount);
        tvStatPendingReviewsCount = findViewById(R.id.tvStatPendingReviewsCount);
        tvStatReviewedCount = findViewById(R.id.tvStatReviewedCount);
        tvStatDraftFileCount = findViewById(R.id.tvStatDraftFileCount);

        btTask = findViewById(R.id.btTask);
        btChat = findViewById(R.id.btChat);
        btFiles = findViewById(R.id.btFiles);
        btMilestones = findViewById(R.id.btMilestones);
        btProjects = findViewById(R.id.btProjects);
        btTeams = findViewById(R.id.btTeams);
        btAssessment = findViewById(R.id.btAssessment);
        btMyQuiz = findViewById(R.id.btMyQuiz);
        btMyClassroom = findViewById(R.id.btMyClassroom);

        if (flNotificationBtn != null) {
            flNotificationBtn.setOnClickListener(v -> openTargetActivity(NotificationActivity.class));
        }

        flCalendarBtn = findViewById(R.id.flCalendarBtn);
        if (flCalendarBtn != null) {
            flCalendarBtn.setOnClickListener(v -> openTargetActivity(CalendarActivity.class));
        }

        flProfileBtn = findViewById(R.id.flProfileBtn);
        if (flProfileBtn != null) {
            flProfileBtn.setOnClickListener(v -> openTargetActivity(UserProfileActivity.class));
        }

        btLogout = findViewById(R.id.flLogoutBtn); // 換成你 XML 實際 ID
        if (btLogout != null) {
            btLogout.setOnClickListener(v -> logoutAndReturnLogin());
        }

        if (spProjects != null) {
            spProjects.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
                @Override
                public void onItemSelected(AdapterView<?> parent, View view, int position, long id) {
                    if (position >= 0 && position < projectList.size()) {
                        ProjectSummary chosen = projectList.get(position);
                        selectedProjectId = chosen.id;
                        getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE)
                                .edit()
                                .putInt(EXTRA_PROJECT_ID, selectedProjectId)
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

    private void setupDropdownNavigationBoard() {
        if (llNavDropdownBody != null) {
            llNavDropdownBody.setVisibility(isNavDropdownExpanded ? View.VISIBLE : View.GONE);
        }
        if (tvNavDropdownArrow != null) {
            tvNavDropdownArrow.setText(isNavDropdownExpanded ? "▾" : "▸");
        }
        if (flNavDropdownHeader != null && llNavDropdownBody != null) {
            flNavDropdownHeader.setOnClickListener(v -> {
                isNavDropdownExpanded = !isNavDropdownExpanded;
                llNavDropdownBody.setVisibility(isNavDropdownExpanded ? View.VISIBLE : View.GONE);
                if (tvNavDropdownArrow != null) {
                    tvNavDropdownArrow.setText(isNavDropdownExpanded ? "▾" : "▸");
                }
            });
        }
    }

    private void setupQuickActions() {
        if (btTask != null) {
            btTask.setOnClickListener(v -> openTargetActivity(StuTasksActivity.class));
        }
        if (btChat != null) {
            btChat.setOnClickListener(v -> openTargetActivity(GroupChactActivity.class));
        }
        if (btFiles != null) {
            btFiles.setOnClickListener(v -> openTargetActivity(StuFilesActivity.class));
        }
        if (btMilestones != null) {
            btMilestones.setOnClickListener(v -> openTargetActivity(StuMilestonesActivity.class));
        }
        if (btProjects != null) {
            btProjects.setOnClickListener(v -> openTargetActivity(StuProjectsActivity.class));
        }
        if (btTeams != null) {
            btTeams.setOnClickListener(v -> openTargetActivity(StuTeamsActivity.class));
        }
        if (btAssessment != null) {
            btAssessment.setOnClickListener(v -> openTargetActivity(AssessmentActivity.class));
        }
        if (btMyQuiz != null) {
            btMyQuiz.setOnClickListener(v -> openTargetActivity(MyQuizActivity.class));
        }
        if (btMyClassroom != null) {
            btMyClassroom.setOnClickListener(v -> openTargetActivity(MyClassroomActivity.class));
        }
    }

    private void openTargetActivity(Class<?> targetClass) {
        Intent intent = new Intent(StuHomeActivity.this, targetClass);
        intent.putExtra("user_id", currentUserId);
        intent.putExtra("student_id", currentStudentId);
        intent.putExtra("role", currentRole);
        intent.putExtra(LoginActivity.KEY_USER_ID, currentUserId);
        intent.putExtra(LoginActivity.KEY_USER_USERNAME, currentUsername);
        intent.putExtra(LoginActivity.KEY_USER_EMAIL, currentEmail);
        intent.putExtra(LoginActivity.KEY_USER_ROLE, currentRole);
        intent.putExtra(LoginActivity.KEY_USER_AVATAR_URL, currentAvatarUrl);
        intent.putExtra(LoginActivity.KEY_TWO_FA_ENABLED, currentTwoFaEnabled);
        intent.putExtra(LoginActivity.EXTRA_IS_ROOT_MODE, isRootMode);
        intent.putExtra(LoginActivity.EXTRA_ROOT_TARGET_PORTAL, rootTargetPortal);
        intent.putExtra(VerifyActivity.EXTRA_STUDENT_ID, currentStudentId);
        intent.putExtra(EXTRA_PROJECT_ID, selectedProjectId);
        startActivity(intent);
    }

    private void refreshSessionAndDashboard(Intent intent) {
        loadSessionData(intent);
        resolveStudentIdByUserId(currentUserId);
        bindWelcomeHeader();
        bindUnreadNotifications();
        loadStudentProjects();
        bindDashboardStats(selectedProjectId);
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
        isRootMode = intent.getBooleanExtra(
                LoginActivity.EXTRA_IS_ROOT_MODE,
                prefs.getBoolean(LoginActivity.EXTRA_IS_ROOT_MODE, false)
        );
        String extraPortal = intent.getStringExtra(LoginActivity.EXTRA_ROOT_TARGET_PORTAL);
        rootTargetPortal = !TextUtils.isEmpty(extraPortal)
                ? extraPortal
                : prefs.getString(LoginActivity.KEY_ROOT_TARGET_PORTAL, LoginActivity.PORTAL_STUDENT);
        selectedProjectId = intent.getIntExtra(
                EXTRA_PROJECT_ID,
                prefs.getInt(EXTRA_PROJECT_ID, -1)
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

    private void bindWelcomeHeader() {
        if (tvWellBack != null) {
            String displayName = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Student";
            String suffix = isRootMode ? " [ROOT]" : "";
            tvWellBack.setText("Welcome! " + displayName + suffix);
        }
    }

    private void bindUnreadNotifications() {
        if (tvUnread == null) return;
        int unread = currentUserId >= 0 ? METAdbHelper.getUnreadNotificationCount(currentUserId) : 0;
        tvUnread.setText(String.valueOf(unread));
        tvUnread.setVisibility(unread > 0 ? View.VISIBLE : View.GONE);
    }

    private void showLatestNotificationsToast() {
        if (currentUserId < 0) {
            Toast.makeText(this, "No new notifications", Toast.LENGTH_SHORT).show();
            return;
        }
        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        String sql = "SELECT title, body FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY id DESC LIMIT 1";
        try (Cursor cursor = db.rawQuery(sql, new String[]{String.valueOf(currentUserId)})) {
            if (cursor.moveToFirst()) {
                String title = cursor.getString(cursor.getColumnIndexOrThrow("title"));
                String body = cursor.getString(cursor.getColumnIndexOrThrow("body"));
                Toast.makeText(this, title + ": " + body, Toast.LENGTH_LONG).show();
                return;
            }
        } catch (Exception ignored) {
        }
        Toast.makeText(this, "No new notifications", Toast.LENGTH_SHORT).show();
    }

    private void loadStudentProjects() {
        projectList.clear();
        SQLiteDatabase db = METAdbHelper.getReadableDatabase();

        String sql;
        String[] args;
        if (currentStudentId >= 0 && !isRootMode) {
            sql = "SELECT DISTINCT p.id, p.name, COALESCE(p.progress, 0) AS progress, p.status, COALESCE(c.semester, '') AS semester " +
                    "FROM group_members gm " +
                    "INNER JOIN \"groups\" g ON g.id = gm.group_id " +
                    "INNER JOIN projects p ON p.id = g.project_id " +
                    "LEFT JOIN courses c ON c.id = p.course_id " +
                    "WHERE gm.student_id = ? " +
                    "ORDER BY p.id ASC";
            args = new String[]{String.valueOf(currentStudentId)};
        } else {
            sql = "SELECT p.id, p.name, COALESCE(p.progress, 0) AS progress, p.status, COALESCE(c.semester, '') AS semester " +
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
                projectList.add(new ProjectSummary(id, name, progress, status, semester));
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

        if (spProjects != null) {
            List<String> names = new ArrayList<>();
            for (ProjectSummary item : projectList) {
                names.add(item.name);
            }
            if (names.isEmpty()) {
                names.add("No Projects");
            }

            ArrayAdapter<String> adapter = new ArrayAdapter<>(
                    this,
                    android.R.layout.simple_spinner_item,
                    names
            );
            adapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
            spProjects.setAdapter(adapter);
            if (!projectList.isEmpty()) {
                spProjects.setSelection(targetIndex, false);
            }
        }

        if (!projectList.isEmpty()) {
            bindProjectSummary(projectList.get(targetIndex));
        } else {
            selectedProjectId = -1;
            if (tvProgress != null) tvProgress.setText("0.00%");
            if (pbProgress != null) pbProgress.setProgress(0);
            if (tvPeriod != null) tvPeriod.setText("Period: N/A");
            bindDashboardStats(-1);
        }
    }

    private void bindProjectSummary(ProjectSummary project) {
        selectedProjectId = project.id;
        if (tvProgress != null) {
            tvProgress.setText(String.format(Locale.getDefault(), "%.2f%%", (double) project.progress));
        }
        if (pbProgress != null) {
            pbProgress.setProgress(project.progress);
        }
        if (tvPeriod != null) {
            String periodLabel = !TextUtils.isEmpty(project.semester)
                    ? project.semester + " · " + project.status
                    : "Status: " + project.status;
            tvPeriod.setText(periodLabel);
        }
        if (cvUnifiedDashboardBoard != null) {
            cvUnifiedDashboardBoard.invalidate();
        }
        bindDashboardStats(selectedProjectId);
    }

    private void bindDashboardStats(int projectId) {
        int todoCount = 0;
        int inProgressCount = 0;
        int completedCount = 0;
        int pendingReviewsCount = 0;
        int reviewedCount = 0;
        int draftFileCount = 0;

        if (projectId >= 0 && METAdbHelper != null) {
            SQLiteDatabase db = METAdbHelper.getReadableDatabase();
            String taskSql = "SELECT status, COUNT(*) AS cnt FROM tasks WHERE project_id = ? GROUP BY status";
            try (Cursor cursor = db.rawQuery(taskSql, new String[]{String.valueOf(projectId)})) {
                while (cursor.moveToNext()) {
                    String status = cursor.getString(cursor.getColumnIndexOrThrow("status"));
                    int cnt = cursor.getInt(cursor.getColumnIndexOrThrow("cnt"));
                    if ("Pending".equalsIgnoreCase(status)) {
                        todoCount += cnt;
                    } else if ("In Progress".equalsIgnoreCase(status)) {
                        inProgressCount += cnt;
                    } else if ("Completed".equalsIgnoreCase(status)) {
                        completedCount += cnt;
                    }
                }
            } catch (Exception ignored) {
            }

            boolean loadedFromFiles = false;
            String fileSql = "SELECT review_status, COUNT(*) AS cnt FROM files WHERE project_id = ? GROUP BY review_status";
            try (Cursor cursor = db.rawQuery(fileSql, new String[]{String.valueOf(projectId)})) {
                while (cursor.moveToNext()) {
                    loadedFromFiles = true;
                    String reviewStatus = cursor.getString(cursor.getColumnIndexOrThrow("review_status"));
                    int cnt = cursor.getInt(cursor.getColumnIndexOrThrow("cnt"));
                    if ("Pending Review".equalsIgnoreCase(reviewStatus)) {
                        pendingReviewsCount += cnt;
                    } else if ("Approved".equalsIgnoreCase(reviewStatus)) {
                        reviewedCount += cnt;
                    } else if ("Needs Revision".equalsIgnoreCase(reviewStatus)) {
                        draftFileCount += cnt;
                    }
                }
            } catch (Exception ignored) {
            }

            if (!loadedFromFiles) {
                String legacyFileSql = "SELECT review_status, COUNT(*) AS cnt FROM project_files WHERE project_id = ? GROUP BY review_status";
                try (Cursor cursor = db.rawQuery(legacyFileSql, new String[]{String.valueOf(projectId)})) {
                    while (cursor.moveToNext()) {
                        String reviewStatus = cursor.getString(cursor.getColumnIndexOrThrow("review_status"));
                        int cnt = cursor.getInt(cursor.getColumnIndexOrThrow("cnt"));
                        if ("Pending Review".equalsIgnoreCase(reviewStatus)) {
                            pendingReviewsCount += cnt;
                        } else if ("Approved".equalsIgnoreCase(reviewStatus)) {
                            reviewedCount += cnt;
                        } else if ("Needs Revision".equalsIgnoreCase(reviewStatus)) {
                            draftFileCount += cnt;
                        }
                    }
                } catch (Exception ignored) {
                }
            }
        }

        if (tvStatTodoCount != null) tvStatTodoCount.setText(String.valueOf(todoCount));
        if (tvStatInProgressCount != null) tvStatInProgressCount.setText(String.valueOf(inProgressCount));
        if (tvStatCompletedCount != null) tvStatCompletedCount.setText(String.valueOf(completedCount));
        if (tvStatPendingReviewsCount != null) tvStatPendingReviewsCount.setText(String.valueOf(pendingReviewsCount));
        if (tvStatReviewedCount != null) tvStatReviewedCount.setText(String.valueOf(reviewedCount));
        if (tvStatDraftFileCount != null) tvStatDraftFileCount.setText(String.valueOf(draftFileCount));
    }

    protected void logoutAndReturnLogin() {
        new androidx.appcompat.app.AlertDialog.Builder(this)
                .setTitle("Sign-Off Confirmation")
                .setMessage("Sure to log out this account?")
                .setPositiveButton("Log out", (dialog, which) -> {
                    getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE).edit().clear().apply();
                    Toast.makeText(this, "Logged out", Toast.LENGTH_SHORT).show();
                    Intent intent = new Intent(StuHomeActivity.this, LoginActivity.class);
                    intent.setFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK);
                    startActivity(intent);
                    finish();
                })
                .setNegativeButton("Cancel", (dialog, which) -> dialog.dismiss())
                .show();
    }

    private static class ProjectSummary {
        final int id;
        final String name;
        final int progress;
        final String status;
        final String semester;

        ProjectSummary(int id, String name, int progress, String status, String semester) {
            this.id = id;
            this.name = name;
            this.progress = progress;
            this.status = status;
            this.semester = semester;
        }
    }
}
