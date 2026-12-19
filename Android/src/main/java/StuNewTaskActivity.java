package com.example.teambox_alpha;

import android.app.AlertDialog;
import android.app.DatePickerDialog;
import android.content.ContentValues;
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
import android.widget.ImageButton;
import android.widget.LinearLayout;
import android.widget.Spinner;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import com.google.android.material.chip.Chip;
import com.google.android.material.chip.ChipGroup;
import com.google.android.material.textfield.TextInputEditText;
import com.google.android.material.textfield.TextInputLayout;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Calendar;
import java.util.Date;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Set;

public class StuNewTaskActivity extends AppCompatActivity {

    private TeamBoxMetaDBhelper METAdbHelper;

    private int currentUserId = -1;
    private String currentUsername = "";
    private String currentRole = "";
    private int currentStudentId = -1;
    private int incomingProjectId = -1;
    private int selectedProjectId = -1;
    private Integer selectedGroupId = null;
    private boolean isUpdatingProjectSpinner = false;

    private ImageButton btCancel;
    private Button btCancel2;
    private Button btSave;
    private Spinner spProject;
    private TextView tvCreator;
    private TextView tvStudentBadge;
    private TextInputLayout tilTaskTitle;
    private TextInputEditText etTaskTitle;
    private TextInputEditText etTaskDescription;

    private LinearLayout llMultiAssignTrigger;
    private TextView tvSelectedAssigneesSummary;
    private ChipGroup cgSelectedAssignees;

    private TextInputLayout tilDueDate;
    private TextInputEditText etDueDate;
    private ChipGroup chipGroupPriority;
    private ChipGroup chipGroupStatus;

    private final List<ProjectOption> projectOptions = new ArrayList<>();
    private final List<MemberOption> memberOptions = new ArrayList<>();
    private final Set<Integer> selectedStudentIds = new LinkedHashSet<>();

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_stu_new_task);

        View rootView = findViewById(R.id.flCreateTask);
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
        loadSessionAndIntent(getIntent());
        resolveStudentIdByUserId(currentUserId);
        initViews();
        bindHeaderInfo();
        loadProjectsIntoSpinner();
        loadGroupMembersForProject(selectedProjectId);
    }

    private void loadSessionAndIntent(Intent intent) {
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
            currentUsername = prefs.getString(LoginActivity.KEY_USER_USERNAME, "Student");
        }
        currentRole = intent.getStringExtra(LoginActivity.KEY_USER_ROLE);
        if (TextUtils.isEmpty(currentRole)) {
            currentRole = prefs.getString(LoginActivity.KEY_USER_ROLE, "Student");
        }
        incomingProjectId = intent.getIntExtra("project_id", -1);
    }

    private void resolveStudentIdByUserId(int userId) {
        if (currentStudentId >= 0 || userId < 0) return;
        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        try (Cursor cursor = db.rawQuery(
                "SELECT id FROM students WHERE user_id = ? LIMIT 1",
                new String[]{String.valueOf(userId)}
        )) {
            if (cursor.moveToFirst()) {
                currentStudentId = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
            }
        }
    }

    private void initViews() {
        btCancel = findViewById(R.id.btCancel);
        btCancel2 = findViewById(R.id.btCancel2);
        btSave = findViewById(R.id.btSave);
        spProject = findViewById(R.id.spProject);
        tvCreator = findViewById(R.id.tvCreator);
        tvStudentBadge = findViewById(R.id.tvStudentBadge);
        tilTaskTitle = findViewById(R.id.tilTaskTitle);
        etTaskTitle = findViewById(R.id.etTaskTitle);
        etTaskDescription = findViewById(R.id.etTaskDescription);

        llMultiAssignTrigger = findViewById(R.id.llMultiAssignTrigger);
        tvSelectedAssigneesSummary = findViewById(R.id.tvSelectedAssigneesSummary);
        cgSelectedAssignees = findViewById(R.id.cgSelectedAssignees);

        tilDueDate = findViewById(R.id.tilDueDate);
        etDueDate = findViewById(R.id.etDueDate);
        chipGroupPriority = findViewById(R.id.chipGroupPriority);
        chipGroupStatus = findViewById(R.id.chipGroupStatus);

        View.OnClickListener cancelListener = v -> finish();
        if (btCancel != null) btCancel.setOnClickListener(cancelListener);
        if (btCancel2 != null) btCancel2.setOnClickListener(cancelListener);

        if (llMultiAssignTrigger != null) {
            llMultiAssignTrigger.setOnClickListener(v -> showMultiMemberDialog());
        }

        if (etDueDate != null) {
            etDueDate.setOnClickListener(v -> showDatePicker());
        }

        if (spProject != null) {
            spProject.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
                @Override
                public void onItemSelected(AdapterView<?> parent, View view, int position, long id) {
                    if (isUpdatingProjectSpinner) {
                        return;
                    }
                    if (position >= 0 && position < projectOptions.size()) {
                        ProjectOption opt = projectOptions.get(position);
                        selectedProjectId = opt.id;
                        selectedGroupId = opt.groupId;
                        loadGroupMembersForProject(selectedProjectId);
                    }
                }

                @Override
                public void onNothingSelected(AdapterView<?> parent) {
                }
            });
        }

        if (btSave != null) {
            btSave.setOnClickListener(v -> saveNewTask());
        }
    }

    private void bindHeaderInfo() {
        if (tvCreator != null) {
            tvCreator.setText("Creator: " + (!TextUtils.isEmpty(currentUsername) ? currentUsername : "Student"));
        }
        if (tvStudentBadge != null && !TextUtils.isEmpty(currentRole)) {
            String badge = currentRole.substring(0, 1).toUpperCase(Locale.getDefault())
                    + currentRole.substring(1);
            tvStudentBadge.setText(badge);
        }
    }

    private void loadProjectsIntoSpinner() {
        projectOptions.clear();
        SQLiteDatabase db = METAdbHelper.getReadableDatabase();

        String sql;
        String[] args;
        if (currentStudentId >= 0) {
            sql = "SELECT DISTINCT p.id, p.name, g.id AS group_id " +
                    "FROM group_members gm " +
                    "INNER JOIN \"groups\" g ON g.id = gm.group_id " +
                    "INNER JOIN projects p ON p.id = g.project_id " +
                    "WHERE gm.student_id = ? " +
                    "ORDER BY p.id ASC";
            args = new String[]{String.valueOf(currentStudentId)};
        } else {
            sql = "SELECT p.id, p.name, " +
                    "(SELECT g.id FROM \"groups\" g WHERE g.project_id = p.id ORDER BY g.id ASC LIMIT 1) AS group_id " +
                    "FROM projects p ORDER BY p.id ASC";
            args = null;
        }

        try (Cursor cursor = db.rawQuery(sql, args)) {
            while (cursor.moveToNext()) {
                int id = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
                String name = cursor.getString(cursor.getColumnIndexOrThrow("name"));
                int grpIdx = cursor.getColumnIndexOrThrow("group_id");
                Integer groupId = cursor.isNull(grpIdx) ? null : cursor.getInt(grpIdx);
                projectOptions.add(new ProjectOption(id, name, groupId));
            }
        }

        List<String> titles = new ArrayList<>();
        int targetIndex = 0;
        for (int i = 0; i < projectOptions.size(); i++) {
            ProjectOption p = projectOptions.get(i);
            titles.add(p.name);
            if (p.id == incomingProjectId) {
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
            if (!projectOptions.isEmpty()) {
                spProject.setSelection(targetIndex, false);
                selectedProjectId = projectOptions.get(targetIndex).id;
                selectedGroupId = projectOptions.get(targetIndex).groupId;
            }
            isUpdatingProjectSpinner = false;
        }
    }

    private void loadGroupMembersForProject(int projectId) {
        memberOptions.clear();
        selectedStudentIds.clear();

        if (projectId >= 0) {
            SQLiteDatabase db = METAdbHelper.getReadableDatabase();
            String sql = "SELECT DISTINCT s.id AS student_id, u.username " +
                    "FROM group_members gm " +
                    "INNER JOIN \"groups\" g ON g.id = gm.group_id " +
                    "INNER JOIN students s ON s.id = gm.student_id " +
                    "INNER JOIN users u ON u.id = s.user_id " +
                    "WHERE g.project_id = ? " +
                    "ORDER BY s.id ASC";
            try (Cursor cursor = db.rawQuery(sql, new String[]{String.valueOf(projectId)})) {
                while (cursor.moveToNext()) {
                    int sid = cursor.getInt(cursor.getColumnIndexOrThrow("student_id"));
                    String uname = cursor.getString(cursor.getColumnIndexOrThrow("username"));
                    memberOptions.add(new MemberOption(sid, uname));
                }
            } catch (Exception ignored) {
            }
        }

        if (currentStudentId >= 0) {
            for (MemberOption m : memberOptions) {
                if (m.studentId != null && m.studentId == currentStudentId) {
                    selectedStudentIds.add(m.studentId);
                    break;
                }
            }
        }

        refreshSelectedAssigneesUi();
    }

    private void showMultiMemberDialog() {
        if (memberOptions.isEmpty()) {
            Toast.makeText(this, "No group members found for this project", Toast.LENGTH_SHORT).show();
            return;
        }

        String[] labels = new String[memberOptions.size()];
        boolean[] checked = new boolean[memberOptions.size()];
        for (int i = 0; i < memberOptions.size(); i++) {
            MemberOption m = memberOptions.get(i);
            labels[i] = m.label;
            checked[i] = m.studentId != null && selectedStudentIds.contains(m.studentId);
        }

        new AlertDialog.Builder(this)
                .setTitle("Assign To (Select 1 or More)")
                .setMultiChoiceItems(labels, checked, (dialog, which, isChecked) -> {
                    Integer sid = memberOptions.get(which).studentId;
                    if (sid != null) {
                        if (isChecked) {
                            selectedStudentIds.add(sid);
                        } else {
                            selectedStudentIds.remove(sid);
                        }
                    }
                })
                .setPositiveButton("Confirm", (dialog, which) -> refreshSelectedAssigneesUi())
                .setNeutralButton("Clear", (dialog, which) -> {
                    selectedStudentIds.clear();
                    refreshSelectedAssigneesUi();
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void refreshSelectedAssigneesUi() {
        List<MemberOption> chosen = new ArrayList<>();
        for (MemberOption m : memberOptions) {
            if (m.studentId != null && selectedStudentIds.contains(m.studentId)) {
                chosen.add(m);
            }
        }

        if (tvSelectedAssigneesSummary != null) {
            if (chosen.isEmpty()) {
                tvSelectedAssigneesSummary.setText("Select group members (0 selected)");
            } else {
                List<String> names = new ArrayList<>();
                for (MemberOption m : chosen) {
                    names.add(m.label);
                }
                tvSelectedAssigneesSummary.setText(TextUtils.join(", ", names));
            }
        }

        if (cgSelectedAssignees != null) {
            cgSelectedAssignees.removeAllViews();
            cgSelectedAssignees.setVisibility(chosen.isEmpty() ? View.GONE : View.VISIBLE);
            for (MemberOption m : chosen) {
                Chip chip = new Chip(this);
                chip.setText(m.label);
                chip.setCloseIconVisible(true);
                chip.setOnCloseIconClickListener(v -> {
                    if (m.studentId != null) {
                        selectedStudentIds.remove(m.studentId);
                        refreshSelectedAssigneesUi();
                    }
                });
                cgSelectedAssignees.addView(chip);
            }
        }
    }

    private void saveTaskAssignees(long taskId, List<Integer> studentIds) {
        if (taskId <= 0 || studentIds == null || studentIds.isEmpty()) return;
        SQLiteDatabase db = METAdbHelper.getWritableDatabase();
        db.execSQL("CREATE TABLE IF NOT EXISTS task_assignees (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT, " +
                "task_id INTEGER NOT NULL, " +
                "student_id INTEGER NOT NULL, " +
                "UNIQUE(task_id, student_id))");

        for (Integer sid : studentIds) {
            if (sid != null && sid > 0) {
                ContentValues values = new ContentValues();
                values.put("task_id", taskId);
                values.put("student_id", sid);
                db.insertWithOnConflict("task_assignees", null, values, SQLiteDatabase.CONFLICT_IGNORE);
            }
        }
    }

    private void showDatePicker() {
        Calendar cal = Calendar.getInstance();
        new DatePickerDialog(
                this,
                (view, year, month, dayOfMonth) -> {
                    if (etDueDate != null) {
                        etDueDate.setText(String.format(
                                Locale.getDefault(),
                                "%04d-%02d-%02d",
                                year,
                                month + 1,
                                dayOfMonth
                        ));
                        if (tilDueDate != null) {
                            tilDueDate.setError(null);
                        }
                    }
                },
                cal.get(Calendar.YEAR),
                cal.get(Calendar.MONTH),
                cal.get(Calendar.DAY_OF_MONTH)
        ).show();
    }

    private void saveNewTask() {
        if (selectedProjectId < 0) {
            Toast.makeText(this, "Please select a valid project first", Toast.LENGTH_SHORT).show();
            return;
        }

        String rawTitle = etTaskTitle != null && etTaskTitle.getText() != null
                ? etTaskTitle.getText().toString().trim()
                : "";
        if (TextUtils.isEmpty(rawTitle)) {
            if (tilTaskTitle != null) {
                tilTaskTitle.setError("Task title is required");
            }
            if (etTaskTitle != null) {
                etTaskTitle.requestFocus();
            }
            return;
        }
        if (tilTaskTitle != null) {
            tilTaskTitle.setError(null);
        }

        List<Integer> assignedStudentIds = new ArrayList<>();
        for (MemberOption m : memberOptions) {
            if (m.studentId != null && selectedStudentIds.contains(m.studentId)) {
                assignedStudentIds.add(m.studentId);
            }
        }
        if (assignedStudentIds.isEmpty()) {
            if (llMultiAssignTrigger != null) {
                llMultiAssignTrigger.requestFocus();
            }
            Toast.makeText(this, "Please select at least one member to assign the task to", Toast.LENGTH_SHORT).show();
            return;
        }
        Integer primaryAssignedStudentId = assignedStudentIds.get(0);

        String dueDate = etDueDate != null && etDueDate.getText() != null
                ? etDueDate.getText().toString().trim()
                : "";
        if (TextUtils.isEmpty(dueDate)) {
            if (tilDueDate != null) {
                tilDueDate.setError("Due date is required");
            }
            if (etDueDate != null) {
                etDueDate.requestFocus();
            }
            Toast.makeText(this, "Please select a due date", Toast.LENGTH_SHORT).show();
            return;
        }
        if (tilDueDate != null) {
            tilDueDate.setError(null);
        }

        String priority = "Medium";
        if (chipGroupPriority != null) {
            int checkedPriorityId = chipGroupPriority.getCheckedChipId();
            if (checkedPriorityId == R.id.chipLow) {
                priority = "Low";
            } else if (checkedPriorityId == R.id.chipHigh) {
                priority = "High";
            }
        }

        String description = etTaskDescription != null && etTaskDescription.getText() != null
                ? etTaskDescription.getText().toString().trim()
                : "";

        String status = "Pending";
        if (chipGroupStatus != null) {
            int checkedId = chipGroupStatus.getCheckedChipId();
            if (checkedId == R.id.chipInProgress) {
                status = "In Progress";
            } else if (checkedId == R.id.chipCompleted) {
                status = "Completed";
            } else {
                status = "Pending";
            }
        }

        long newTaskId = METAdbHelper.insertTask(
                selectedProjectId,
                selectedGroupId,
                primaryAssignedStudentId,
                rawTitle,
                description,
                priority,
                status,
                dueDate
        );

        if (newTaskId == -1) {
            Toast.makeText(this, "Failed to create task", Toast.LENGTH_SHORT).show();
            return;
        }

        saveTaskAssignees(newTaskId, assignedStudentIds);
        for (Integer sid : assignedStudentIds) {
            notifyAssignedStudent(sid, (int) newTaskId, rawTitle);
        }

        Toast.makeText(this, "Task created (#" + newTaskId + ")", Toast.LENGTH_SHORT).show();
        setResult(RESULT_OK);
        finish();
    }

    private void notifyAssignedStudent(int assignedStudentId, int createdTaskId, String title) {
        if (assignedStudentId <= 0) return;
        SQLiteDatabase db = METAdbHelper.getWritableDatabase();
        try (Cursor cursor = db.rawQuery(
                "SELECT user_id FROM students WHERE id = ? LIMIT 1",
                new String[]{String.valueOf(assignedStudentId)}
        )) {
            if (cursor.moveToFirst()) {
                int targetUserId = cursor.getInt(0);
                if (targetUserId >= 0 && targetUserId != currentUserId) {
                    String timestamp = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());
                    ContentValues values = new ContentValues();
                    values.put("user_id", targetUserId);
                    values.put("title", "New Task Assigned");
                    values.put("body", currentUsername + " assigned \"" + title + "\" to you.");
                    values.put("target_type", "task");
                    values.put("target_id", createdTaskId);
                    values.put("is_read", 0);
                    values.put("created_at", timestamp);
                    db.insert("notifications", null, values);
                }
            }
        } catch (Exception ignored) {
        }
    }

    private static class ProjectOption {
        final int id;
        final String name;
        final Integer groupId;

        ProjectOption(int id, String name, Integer groupId) {
            this.id = id;
            this.name = name;
            this.groupId = groupId;
        }
    }

    private static class MemberOption {
        final Integer studentId;
        final String label;

        MemberOption(Integer studentId, String label) {
            this.studentId = studentId;
            this.label = label;
        }
    }
}
