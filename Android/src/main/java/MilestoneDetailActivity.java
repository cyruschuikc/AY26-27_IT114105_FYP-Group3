package com.example.teambox_alpha;

import android.app.DatePickerDialog;
import android.content.ContentValues;
import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.graphics.Color;
import android.os.Bundle;
import android.text.TextUtils;
import android.util.Log;
import android.view.View;
import android.widget.FrameLayout;
import android.widget.ImageButton;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import com.google.android.material.button.MaterialButton;
import com.google.android.material.chip.Chip;
import com.google.android.material.chip.ChipGroup;
import com.google.android.material.textfield.TextInputEditText;

import java.util.Calendar;
import java.util.Locale;

public class MilestoneDetailActivity extends AppCompatActivity {

    private static final String TAG = "MS_FLOW";

    public static final String EXTRA_MILESTONE_ID = "extra_milestone_id";
    public static final String EXTRA_PROJECT_ID = "extra_project_id";
    public static final String EXTRA_GROUP_ID = "extra_group_id";
    public static final String EXTRA_MILESTONE_TITLE = "extra_milestone_title";
    public static final String EXTRA_MILESTONE_DESC = "extra_milestone_desc";
    public static final String EXTRA_MILESTONE_DUE_DATE = "extra_milestone_due_date";
    public static final String EXTRA_MILESTONE_PCT = "extra_milestone_pct";
    public static final String EXTRA_MILESTONE_STATUS = "extra_milestone_status";
    public static final String EXTRA_MILESTONE_SORT_ORDER = "extra_milestone_sort_order";

    // 權限相關 extras（可選；未傳時會自動由 SharedPreferences 及 SQLite 查詢）
    public static final String EXTRA_USER_ROLE = "extra_user_role";
    public static final String EXTRA_USER_ID = "extra_user_id";
    public static final String EXTRA_STUDENT_ID = "extra_student_id";
    public static final String EXTRA_IS_GROUP_LEADER = "extra_is_group_leader";

    private TeamBoxMetaDBhelper dbHelper;

    private FrameLayout flRoot;
    private FrameLayout flLoadingOverlay;
    private ImageButton btBack;
    private MaterialButton btnToggleEdit;
    private MaterialButton btnMarkCompleted;
    private MaterialButton btnSave;

    private TextView tvOrderBadge;
    private TextView tvStatusBadge;
    private TextView tvTitle;
    private TextView tvProjectAndGroup;
    private TextView tvDueDate;
    private TextView tvProgressValue;
    private TextView tvDesc;
    private ProgressBar pbProgress;

    private ChipGroup chipGroupStatus;
    private Chip chipPending;
    private Chip chipInProgress;
    private Chip chipCompleted;
    private Chip chipOverdue;

    private TextInputEditText etPct;
    private LinearLayout llEditFields;
    private TextInputEditText etEditTitle;
    private TextInputEditText etEditDueDate;
    private TextInputEditText etEditDesc;

    private int milestoneId = -1;
    private int projectId = -1;
    private int groupId = -1;
    private int sortOrder = 1;
    private int completionPct = 0;
    private String milestoneTitle = "";
    private String milestoneDesc = "";
    private String dueDate = "";
    private String status = "Pending";
    private String projectName = "Unassigned Project";
    private String groupName = "All Teams";

    private int currentUserId = -1;
    private int currentStudentId = -1;
    private String currentRole = "";
    private boolean explicitGroupLeader = false;
    private boolean canModifyMilestone = false;

    private boolean isEditing = false;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        Log.d(TAG, "MilestoneDetailActivity onCreate started");

        try {
            EdgeToEdge.enable(this);
            setContentView(R.layout.activity_milestone_detail);

            dbHelper = new TeamBoxMetaDBhelper(this);

            initViews();
            applyWindowInsets();
            readIntentExtras();
            resolveUserContextFromPrefs();
            loadMilestoneFromDb();
            resolveMilestonePermissions();
            bindViews();
            applyPermissionState();
            setupListeners();

            if (getSupportActionBar() != null) {
                getSupportActionBar().hide();
            }
            Log.d(TAG, "MilestoneDetailActivity onCreate finished, id=" + milestoneId + ", canModify=" + canModifyMilestone);
        } catch (Exception e) {
            Log.e(TAG, "MilestoneDetailActivity onCreate failed", e);
            Toast.makeText(this, "Detail error: " + e.getMessage(), Toast.LENGTH_LONG).show();
            finish();
        }
    }

    private void initViews() {
        flRoot = findViewById(R.id.flMilestoneDetailRoot);
        flLoadingOverlay = findViewById(R.id.flMilestoneLoadingOverlay);
        btBack = findViewById(R.id.btBackMilestoneDetail);
        btnToggleEdit = findViewById(R.id.btnToggleEditMilestone);
        btnMarkCompleted = findViewById(R.id.btnMarkMilestoneCompleted);
        btnSave = findViewById(R.id.btnSaveMilestoneDetail);

        tvOrderBadge = findViewById(R.id.tvMilestoneOrderBadge);
        tvStatusBadge = findViewById(R.id.tvMilestoneStatusBadge);
        tvTitle = findViewById(R.id.tvMilestoneDetailTitle);
        tvProjectAndGroup = findViewById(R.id.tvMilestoneProjectAndGroup);
        tvDueDate = findViewById(R.id.tvMilestoneDueDate);
        tvProgressValue = findViewById(R.id.tvMilestoneProgressValue);
        tvDesc = findViewById(R.id.tvMilestoneDetailDesc);
        pbProgress = findViewById(R.id.pbMilestoneDetailProgress);

        chipGroupStatus = findViewById(R.id.chipGroupMilestoneStatus);
        chipPending = findViewById(R.id.chipMsPending);
        chipInProgress = findViewById(R.id.chipMsInProgress);
        chipCompleted = findViewById(R.id.chipMsCompleted);
        chipOverdue = findViewById(R.id.chipMsOverdue);

        etPct = findViewById(R.id.etMilestonePct);
        llEditFields = findViewById(R.id.llMilestoneEditFields);
        etEditTitle = findViewById(R.id.etEditMilestoneTitle);
        etEditDueDate = findViewById(R.id.etEditMilestoneDueDate);
        etEditDesc = findViewById(R.id.etEditMilestoneDesc);
    }

    private void applyWindowInsets() {
        if (flRoot == null) return;
        final View header = findViewById(R.id.flMilestoneHeader);
        final View bottomBar = findViewById(R.id.bottomMilestoneActionBar);
        final int baseBottomPad = bottomBar != null ? bottomBar.getPaddingBottom() : 0;

        ViewCompat.setOnApplyWindowInsetsListener(flRoot, (v, insets) -> {
            Insets systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
            if (header != null) {
                header.setPadding(
                        header.getPaddingLeft(),
                        systemBars.top,
                        header.getPaddingRight(),
                        header.getPaddingBottom()
                );
            }
            if (bottomBar != null) {
                bottomBar.setPadding(
                        bottomBar.getPaddingLeft(),
                        bottomBar.getPaddingTop(),
                        bottomBar.getPaddingRight(),
                        baseBottomPad + systemBars.bottom
                );
            }
            return insets;
        });
    }

    private void readIntentExtras() {
        Intent intent = getIntent();
        if (intent == null) return;

        milestoneId = intent.getIntExtra(EXTRA_MILESTONE_ID, -1);
        projectId = intent.getIntExtra(EXTRA_PROJECT_ID, -1);
        groupId = intent.getIntExtra(EXTRA_GROUP_ID, -1);
        sortOrder = intent.getIntExtra(EXTRA_MILESTONE_SORT_ORDER, 1);
        completionPct = clampPct(intent.getIntExtra(EXTRA_MILESTONE_PCT, 0));

        String extraTitle = intent.getStringExtra(EXTRA_MILESTONE_TITLE);
        String extraDesc = intent.getStringExtra(EXTRA_MILESTONE_DESC);
        String extraDue = intent.getStringExtra(EXTRA_MILESTONE_DUE_DATE);
        String extraStatus = intent.getStringExtra(EXTRA_MILESTONE_STATUS);

        if (extraTitle != null) milestoneTitle = extraTitle;
        if (extraDesc != null) milestoneDesc = extraDesc;
        if (extraDue != null) dueDate = extraDue;
        if (!TextUtils.isEmpty(extraStatus)) status = extraStatus;

        currentUserId = intent.getIntExtra(EXTRA_USER_ID, -1);
        currentStudentId = intent.getIntExtra(EXTRA_STUDENT_ID, -1);
        currentRole = intent.getStringExtra(EXTRA_USER_ROLE);
        explicitGroupLeader = intent.getBooleanExtra(EXTRA_IS_GROUP_LEADER, false);
    }

    private void resolveUserContextFromPrefs() {
        SharedPreferences prefs = getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE);
        if (currentUserId < 0) {
            currentUserId = prefs.getInt(LoginActivity.KEY_USER_ID, -1);
        }
        if (currentStudentId < 0) {
            currentStudentId = prefs.getInt(VerifyActivity.EXTRA_STUDENT_ID, -1);
        }
        if (TextUtils.isEmpty(currentRole)) {
            currentRole = prefs.getString(LoginActivity.KEY_USER_ROLE, "");
        }

        if (dbHelper == null) return;
        SQLiteDatabase db = dbHelper.getReadableDatabase();

        if (currentStudentId < 0 && currentUserId > 0) {
            try (Cursor c = db.rawQuery(
                    "SELECT id FROM students WHERE user_id = ? LIMIT 1",
                    new String[]{String.valueOf(currentUserId)})) {
                if (c.moveToFirst()) {
                    currentStudentId = c.getInt(0);
                }
            } catch (Exception ignored) {
                // Keep default
            }
        }

        if (TextUtils.isEmpty(currentRole) && currentUserId > 0) {
            try (Cursor c = db.rawQuery(
                    "SELECT COALESCE(role, '') FROM users WHERE id = ? LIMIT 1",
                    new String[]{String.valueOf(currentUserId)})) {
                if (c.moveToFirst()) {
                    currentRole = c.getString(0);
                }
            } catch (Exception ignored) {
                // Keep default
            }
        }
    }

    private void loadMilestoneFromDb() {
        if (milestoneId <= 0 || dbHelper == null) return;

        SQLiteDatabase db = dbHelper.getReadableDatabase();
        String sql = "SELECT m.id, m.project_id, COALESCE(p.name, 'Unassigned Project') AS project_name, " +
                "m.group_id, COALESCE(g.name, 'All Teams') AS group_name, " +
                "COALESCE(m.title, '') AS title, COALESCE(m.description, '') AS description, " +
                "COALESCE(m.due_date, '') AS due_date, COALESCE(m.completion_pct, 0) AS completion_pct, " +
                "COALESCE(m.status, 'Pending') AS status, COALESCE(m.sort_order, 1) AS sort_order " +
                "FROM project_milestones m " +
                "LEFT JOIN projects p ON p.id = m.project_id " +
                "LEFT JOIN \"groups\" g ON g.id = m.group_id " +
                "WHERE m.id = ? LIMIT 1";

        try (Cursor c = db.rawQuery(sql, new String[]{String.valueOf(milestoneId)})) {
            if (c.moveToFirst()) {
                milestoneId = c.getInt(0);
                projectId = c.getInt(1);
                projectName = c.getString(2);
                int dbGroupId = c.getInt(3);
                if (dbGroupId > 0) {
                    groupId = dbGroupId;
                }
                groupName = c.getString(4);
                milestoneTitle = c.getString(5);
                milestoneDesc = c.getString(6);
                dueDate = c.getString(7);
                completionPct = clampPct(c.getInt(8));
                status = c.getString(9);
                sortOrder = c.getInt(10);
            }
        } catch (Exception e) {
            Log.e(TAG, "Failed to load milestone from DB", e);
            Toast.makeText(this, "Failed to load milestone", Toast.LENGTH_SHORT).show();
        }

        if (groupId > 0 && "All Teams".equals(groupName)) {
            try (Cursor gc = db.rawQuery(
                    "SELECT COALESCE(name, 'All Teams') FROM \"groups\" WHERE id = ? LIMIT 1",
                    new String[]{String.valueOf(groupId)})) {
                if (gc.moveToFirst()) {
                    groupName = gc.getString(0);
                }
            } catch (Exception ignored) {
                // Keep default groupName
            }
        }
    }

    private void resolveMilestonePermissions() {
        String normalizedRole = currentRole != null ? currentRole.trim().toLowerCase(Locale.ROOT) : "";
        boolean isSupervisor = normalizedRole.contains("supervisor")
                || normalizedRole.contains("teacher")
                || normalizedRole.contains("instructor")
                || normalizedRole.contains("lecturer")
                || normalizedRole.contains("admin");

        if (isSupervisor) {
            canModifyMilestone = true;
            return;
        }

        if (explicitGroupLeader) {
            canModifyMilestone = true;
            return;
        }

        canModifyMilestone = checkGroupLeaderInDb();
    }

    private boolean checkGroupLeaderInDb() {
        if (dbHelper == null) return false;
        SQLiteDatabase db = dbHelper.getReadableDatabase();

        if (groupId > 0 && currentStudentId > 0) {
            try (Cursor c = db.rawQuery(
                    "SELECT role FROM group_members WHERE group_id = ? AND student_id = ? LIMIT 1",
                    new String[]{String.valueOf(groupId), String.valueOf(currentStudentId)})) {
                if (c.moveToFirst() && isLeaderRole(c.getString(0))) {
                    return true;
                }
            } catch (Exception ignored) {
                // Fallback below
            }
        }

        if (projectId > 0 && currentStudentId > 0) {
            try (Cursor c = db.rawQuery(
                    "SELECT gm.role FROM group_members gm " +
                            "INNER JOIN \"groups\" g ON g.id = gm.group_id " +
                            "WHERE g.project_id = ? AND gm.student_id = ?",
                    new String[]{String.valueOf(projectId), String.valueOf(currentStudentId)})) {
                while (c.moveToNext()) {
                    if (isLeaderRole(c.getString(0))) {
                        return true;
                    }
                }
            } catch (Exception ignored) {
                // Ignore if schema differs
            }
        }

        return false;
    }

    private boolean isLeaderRole(String memberRole) {
        if (TextUtils.isEmpty(memberRole)) return false;
        String r = memberRole.trim().toLowerCase(Locale.ROOT);
        return r.contains("leader") || r.equals("lead") || r.equals("pic") || r.equals("1");
    }

    private void applyPermissionState() {
        int actionVisibility = canModifyMilestone ? View.VISIBLE : View.GONE;

        if (btnToggleEdit != null) {
            btnToggleEdit.setVisibility(actionVisibility);
            btnToggleEdit.setEnabled(canModifyMilestone);
        }
        if (btnMarkCompleted != null) {
            btnMarkCompleted.setEnabled(canModifyMilestone);
            btnMarkCompleted.setAlpha(canModifyMilestone ? 1f : 0.45f);
        }
        if (btnSave != null) {
            btnSave.setEnabled(canModifyMilestone);
            btnSave.setAlpha(canModifyMilestone ? 1f : 0.45f);
        }

        setStatusControlsEnabled(canModifyMilestone);

        if (!canModifyMilestone) {
            isEditing = false;
            if (llEditFields != null) {
                llEditFields.setVisibility(View.GONE);
            }
            Toast.makeText(
                    this,
                    "Read-only: only Group/Team Leader or Supervisor can update milestones",
                    Toast.LENGTH_SHORT
            ).show();
        }
    }

    private void setStatusControlsEnabled(boolean enabled) {
        if (chipGroupStatus != null) chipGroupStatus.setEnabled(enabled);
        if (chipPending != null) chipPending.setEnabled(enabled);
        if (chipInProgress != null) chipInProgress.setEnabled(enabled);
        if (chipCompleted != null) chipCompleted.setEnabled(enabled);
        if (chipOverdue != null) chipOverdue.setEnabled(enabled);

        if (etPct != null) {
            etPct.setEnabled(enabled);
            etPct.setFocusable(enabled);
            etPct.setFocusableInTouchMode(enabled);
        }
    }

    private void bindViews() {
        tvOrderBadge.setText(String.format(Locale.getDefault(), "Milestone #%d", sortOrder > 0 ? sortOrder : 1));
        tvTitle.setText(TextUtils.isEmpty(milestoneTitle) ? "Untitled Milestone" : milestoneTitle);
        tvProjectAndGroup.setText("Project: " + projectName + "  |  " + groupName);

        if (TextUtils.isEmpty(dueDate)) {
            tvDueDate.setText("Due: No deadline");
        } else {
            tvDueDate.setText("Due: " + dueDate);
        }

        tvDesc.setText(TextUtils.isEmpty(milestoneDesc) ? "No milestone description." : milestoneDesc);

        pbProgress.setProgress(completionPct);
        tvProgressValue.setText(String.format(Locale.getDefault(), "%d%%", completionPct));
        etPct.setText(String.valueOf(completionPct));

        etEditTitle.setText(milestoneTitle);
        etEditDueDate.setText(dueDate);
        etEditDesc.setText(milestoneDesc);

        applyStatusBadgeStyle(status);
        checkStatusChip(status);
    }

    private void applyStatusBadgeStyle(String st) {
        tvStatusBadge.setText(st);
        if ("Completed".equalsIgnoreCase(st)) {
            tvStatusBadge.setBackgroundColor(Color.parseColor("#DCFCE7"));
            tvStatusBadge.setTextColor(Color.parseColor("#15803D"));
        } else if ("In Progress".equalsIgnoreCase(st)) {
            tvStatusBadge.setBackgroundColor(Color.parseColor("#FEF3C7"));
            tvStatusBadge.setTextColor(Color.parseColor("#B45309"));
        } else if ("Overdue".equalsIgnoreCase(st)) {
            tvStatusBadge.setBackgroundColor(Color.parseColor("#FEE2E2"));
            tvStatusBadge.setTextColor(Color.parseColor("#B91C1C"));
        } else {
            tvStatusBadge.setBackgroundColor(Color.parseColor("#E2E8F0"));
            tvStatusBadge.setTextColor(Color.parseColor("#374151"));
        }
    }

    private void checkStatusChip(String st) {
        if ("Completed".equalsIgnoreCase(st)) {
            chipCompleted.setChecked(true);
        } else if ("In Progress".equalsIgnoreCase(st)) {
            chipInProgress.setChecked(true);
        } else if ("Overdue".equalsIgnoreCase(st)) {
            chipOverdue.setChecked(true);
        } else {
            chipPending.setChecked(true);
        }
    }

    private String getSelectedStatusFromChips() {
        int checkedId = chipGroupStatus.getCheckedChipId();
        if (checkedId == R.id.chipMsCompleted) return "Completed";
        if (checkedId == R.id.chipMsInProgress) return "In Progress";
        if (checkedId == R.id.chipMsOverdue) return "Overdue";
        return "Pending";
    }

    private void setupListeners() {
        btBack.setOnClickListener(v -> finish());

        btnToggleEdit.setOnClickListener(v -> {
            if (!canModifyMilestone) {
                Toast.makeText(this, "Only Group/Team Leader or Supervisor can edit", Toast.LENGTH_SHORT).show();
                return;
            }
            isEditing = !isEditing;
            llEditFields.setVisibility(isEditing ? View.VISIBLE : View.GONE);
            btnToggleEdit.setText(isEditing ? "Cancel" : "Edit");
            if (!isEditing) {
                etEditTitle.setText(milestoneTitle);
                etEditDueDate.setText(dueDate);
                etEditDesc.setText(milestoneDesc);
            }
        });

        etEditDueDate.setOnClickListener(v -> {
            if (canModifyMilestone) {
                showDatePickerDialog();
            }
        });

        btnMarkCompleted.setOnClickListener(v -> {
            if (!canModifyMilestone) {
                Toast.makeText(this, "Only Group/Team Leader or Supervisor can update status", Toast.LENGTH_SHORT).show();
                return;
            }
            status = "Completed";
            completionPct = 100;
            etPct.setText("100");
            checkStatusChip("Completed");
            saveMilestoneChanges();
        });

        btnSave.setOnClickListener(v -> saveMilestoneChanges());
    }

    private void showDatePickerDialog() {
        Calendar cal = Calendar.getInstance();
        String current = etEditDueDate.getText() != null ? etEditDueDate.getText().toString().trim() : "";
        if (current.matches("\\d{4}-\\d{2}-\\d{2}")) {
            String[] parts = current.split("-");
            cal.set(Calendar.YEAR, Integer.parseInt(parts[0]));
            cal.set(Calendar.MONTH, Integer.parseInt(parts[1]) - 1);
            cal.set(Calendar.DAY_OF_MONTH, Integer.parseInt(parts[2]));
        }

        new DatePickerDialog(
                this,
                (view, year, month, dayOfMonth) -> {
                    String formatted = String.format(Locale.US, "%04d-%02d-%02d", year, month + 1, dayOfMonth);
                    etEditDueDate.setText(formatted);
                },
                cal.get(Calendar.YEAR),
                cal.get(Calendar.MONTH),
                cal.get(Calendar.DAY_OF_MONTH)
        ).show();
    }

    private void saveMilestoneChanges() {
        if (!canModifyMilestone) {
            Toast.makeText(this, "Permission denied: Group/Team Leader or Supervisor only", Toast.LENGTH_SHORT).show();
            return;
        }
        if (milestoneId <= 0) {
            Toast.makeText(this, "Invalid milestone ID", Toast.LENGTH_SHORT).show();
            return;
        }

        String rawPct = etPct.getText() != null ? etPct.getText().toString().trim() : "0";
        int parsedPct;
        try {
            parsedPct = clampPct(Integer.parseInt(TextUtils.isEmpty(rawPct) ? "0" : rawPct));
        } catch (NumberFormatException e) {
            parsedPct = completionPct;
        }

        String selectedStatus = getSelectedStatusFromChips();
        if (parsedPct == 100 && !"Completed".equals(selectedStatus)) {
            selectedStatus = "Completed";
        }

        String updatedTitle = milestoneTitle;
        String updatedDue = dueDate;
        String updatedDesc = milestoneDesc;

        if (isEditing) {
            String inputTitle = etEditTitle.getText() != null ? etEditTitle.getText().toString().trim() : "";
            if (TextUtils.isEmpty(inputTitle)) {
                Toast.makeText(this, "Milestone title is required", Toast.LENGTH_SHORT).show();
                return;
            }
            updatedTitle = inputTitle;
            updatedDue = etEditDueDate.getText() != null ? etEditDueDate.getText().toString().trim() : "";
            updatedDesc = etEditDesc.getText() != null ? etEditDesc.getText().toString().trim() : "";
        }

        flLoadingOverlay.setVisibility(View.VISIBLE);
        try {
            SQLiteDatabase db = dbHelper.getWritableDatabase();
            ContentValues values = new ContentValues();
            values.put("title", updatedTitle);
            values.put("description", updatedDesc);
            values.put("due_date", updatedDue);
            values.put("completion_pct", parsedPct);
            values.put("status", selectedStatus);

            int rowsUpdated = db.update(
                    "project_milestones",
                    values,
                    "id = ?",
                    new String[]{String.valueOf(milestoneId)}
            );

            if (rowsUpdated <= 0) {
                Toast.makeText(this, "No milestone record updated", Toast.LENGTH_SHORT).show();
                return;
            }

            milestoneTitle = updatedTitle;
            milestoneDesc = updatedDesc;
            dueDate = updatedDue;
            completionPct = parsedPct;
            status = selectedStatus;

            isEditing = false;
            llEditFields.setVisibility(View.GONE);
            btnToggleEdit.setText("Edit");

            bindViews();

            Intent resultIntent = new Intent();
            resultIntent.putExtra(EXTRA_MILESTONE_ID, milestoneId);
            resultIntent.putExtra(EXTRA_PROJECT_ID, projectId);
            resultIntent.putExtra(EXTRA_GROUP_ID, groupId);
            resultIntent.putExtra(EXTRA_MILESTONE_STATUS, status);
            resultIntent.putExtra(EXTRA_MILESTONE_PCT, completionPct);
            setResult(RESULT_OK, resultIntent);

            Toast.makeText(this, "Milestone updated (" + status + ", " + completionPct + "%)", Toast.LENGTH_SHORT).show();
        } catch (Exception e) {
            Log.e(TAG, "Failed to save milestone", e);
            Toast.makeText(this, "Failed to save milestone", Toast.LENGTH_SHORT).show();
        } finally {
            flLoadingOverlay.setVisibility(View.GONE);
        }
    }

    private int clampPct(int value) {
        if (value < 0) return 0;
        if (value > 100) return 100;
        return value;
    }
}
