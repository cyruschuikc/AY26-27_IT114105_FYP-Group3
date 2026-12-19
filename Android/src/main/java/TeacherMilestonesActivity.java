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

public class TeacherMilestonesActivity extends AppCompatActivity {

    private static final String[] MILESTONE_STATUSES = {
            "Pending", "In Progress", "Completed", "Overdue"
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

    private TextView tvTchMilestonesScope;
    private TextView tvTchMilestonesCountBadge;
    private Spinner spTchMilestonesProjectFilter;
    private EditText etTchSearchMilestone;
    private Button btnTchMsFilterAll;
    private Button btnTchMsFilterPending;
    private Button btnTchMsFilterInProgress;
    private Button btnTchMsFilterCompleted;
    private Button btnTchMsFilterOverdue;
    private ListView lvTeacherMilestones;
    private LinearLayout llTchMilestonesEmpty;
    private FloatingActionButton fabTchAddMilestone;

    private String activeStatusFilter = "All";
    private String activeSearchQuery = "";

    private final List<ProjectOption> projectOptions = new ArrayList<>();
    private final List<GroupOption> groupOptions = new ArrayList<>();
    private final List<MilestoneRecord> allMilestones = new ArrayList<>();
    private final List<MilestoneRecord> displayedMilestones = new ArrayList<>();
    private TeacherMilestoneAdapter adapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_teacher_milestones);

        View rootView = findViewById(R.id.flTeacherMilestonesRoot);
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
        reloadMilestonesAndList();
    }

    @Override
    protected void onNewIntent(@NonNull Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        loadSessionExtras(intent);
        resolveTeacherIdIfNeeded();
        if (tvTchMilestonesScope != null) {
            String actor = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
            tvTchMilestonesScope.setText(actor + (isRootMode ? " [ROOT]" : "") + " · Checkpoints · Deadlines · Sign-off");
        }
        loadProjectFilterOptions();
        reloadMilestonesAndList();
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (metaDbHelper != null) {
            resolveTeacherIdIfNeeded();
            reloadMilestonesAndList();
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
        tvTchMilestonesScope = findViewById(R.id.tvTchMilestonesScope);
        tvTchMilestonesCountBadge = findViewById(R.id.tvTchMilestonesCountBadge);
        spTchMilestonesProjectFilter = findViewById(R.id.spTchMilestonesProjectFilter);
        etTchSearchMilestone = findViewById(R.id.etTchSearchMilestone);
        btnTchMsFilterAll = findViewById(R.id.btnTchMsFilterAll);
        btnTchMsFilterPending = findViewById(R.id.btnTchMsFilterPending);
        btnTchMsFilterInProgress = findViewById(R.id.btnTchMsFilterInProgress);
        btnTchMsFilterCompleted = findViewById(R.id.btnTchMsFilterCompleted);
        btnTchMsFilterOverdue = findViewById(R.id.btnTchMsFilterOverdue);
        lvTeacherMilestones = findViewById(R.id.lvTeacherMilestones);
        llTchMilestonesEmpty = findViewById(R.id.llTchMilestonesEmpty);
        fabTchAddMilestone = findViewById(R.id.fabTchAddMilestone);

        if (tvTchMilestonesScope != null) {
            String actor = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
            tvTchMilestonesScope.setText(actor + (isRootMode ? " [ROOT]" : "") + " · Checkpoints · Deadlines · Sign-off");
        }

        adapter = new TeacherMilestoneAdapter();
        if (lvTeacherMilestones != null) {
            lvTeacherMilestones.setAdapter(adapter);
            if (llTchMilestonesEmpty != null) {
                lvTeacherMilestones.setEmptyView(llTchMilestonesEmpty);
            }
        }
    }

    private void setupListeners() {
        if (spTchMilestonesProjectFilter != null) {
            spTchMilestonesProjectFilter.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
                @Override
                public void onItemSelected(AdapterView<?> parent, View view, int position, long id) {
                    if (position >= 0 && position < projectOptions.size()) {
                        int chosenId = projectOptions.get(position).id;
                        projectFilterId = chosenId;
                        if (chosenId >= 0) {
                            persistSelectedProject(chosenId);
                        }
                        reloadMilestonesAndList();
                    }
                }

                @Override
                public void onNothingSelected(AdapterView<?> parent) {
                }
            });
        }

        if (btnTchMsFilterAll != null) {
            btnTchMsFilterAll.setOnClickListener(v -> {
                activeStatusFilter = "All";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchMsFilterPending != null) {
            btnTchMsFilterPending.setOnClickListener(v -> {
                activeStatusFilter = "Pending";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchMsFilterInProgress != null) {
            btnTchMsFilterInProgress.setOnClickListener(v -> {
                activeStatusFilter = "In Progress";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchMsFilterCompleted != null) {
            btnTchMsFilterCompleted.setOnClickListener(v -> {
                activeStatusFilter = "Completed";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchMsFilterOverdue != null) {
            btnTchMsFilterOverdue.setOnClickListener(v -> {
                activeStatusFilter = "Overdue";
                updateFilterStyles();
                applyFilters();
            });
        }

        if (etTchSearchMilestone != null) {
            etTchSearchMilestone.addTextChangedListener(new TextWatcher() {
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

        if (lvTeacherMilestones != null) {
            lvTeacherMilestones.setOnItemClickListener((parent, view, position, id) -> {
                if (position < 0 || position >= displayedMilestones.size()) return;
                MilestoneRecord item = displayedMilestones.get(position);
                persistSelectedProject(item.projectId);
                showUpdateMilestoneDialog(item);
            });
        }

        if (fabTchAddMilestone != null) {
            fabTchAddMilestone.setOnClickListener(v -> showAddMilestoneDialog());
        }

        updateFilterStyles();
    }

    private void updateFilterStyles() {
        styleFilterButton(btnTchMsFilterAll, "All".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchMsFilterPending, "Pending".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchMsFilterInProgress, "In Progress".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchMsFilterCompleted, "Completed".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchMsFilterOverdue, "Overdue".equalsIgnoreCase(activeStatusFilter));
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

        if (spTchMilestonesProjectFilter != null) {
            List<String> labels = new ArrayList<>();
            for (ProjectOption opt : projectOptions) {
                labels.add(opt.name);
            }
            ArrayAdapter<String> spAdapter = new ArrayAdapter<>(
                    this, android.R.layout.simple_spinner_item, labels
            );
            spAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
            spTchMilestonesProjectFilter.setAdapter(spAdapter);
            spTchMilestonesProjectFilter.setSelection(targetPos, false);
        }
    }

    private void loadGroupsForProject(int projectId) {
        groupOptions.clear();
        groupOptions.add(new GroupOption(-1, "All Teams (Project-wide)"));
        if (projectId < 0 || metaDbHelper == null) return;

        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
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

    private void reloadMilestonesAndList() {
        loadMilestonesFromDb();
        applyFilters();
    }

    private void loadMilestonesFromDb() {
        allMilestones.clear();
        if (metaDbHelper == null) return;

        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        StringBuilder sql = new StringBuilder(
                "SELECT m.id, " +
                        "m.project_id, " +
                        "COALESCE(p.name, 'Unassigned Project') AS project_name, " +
                        "m.group_id, " +
                        "COALESCE(g.name, 'All Teams') AS group_name, " +
                        "COALESCE(m.title, '') AS title, " +
                        "COALESCE(m.description, '') AS description, " +
                        "COALESCE(m.due_date, '') AS due_date, " +
                        "COALESCE(m.completion_pct, 0) AS completion_pct, " +
                        "COALESCE(m.status, 'Pending') AS status, " +
                        "COALESCE(m.sort_order, 1) AS sort_order " +
                        "FROM project_milestones m " +
                        "LEFT JOIN projects p ON p.id = m.project_id " +
                        "LEFT JOIN \"groups\" g ON g.id = m.group_id " +
                        "WHERE 1=1 "
        );

        List<String> argsList = new ArrayList<>();
        if (currentTeacherId >= 0 && !isRootMode) {
            sql.append("AND p.supervisor_id = ? ");
            argsList.add(String.valueOf(currentTeacherId));
        }
        if (projectFilterId >= 0) {
            sql.append("AND m.project_id = ? ");
            argsList.add(String.valueOf(projectFilterId));
        }
        sql.append("ORDER BY m.sort_order ASC, m.id ASC");

        try (Cursor c = db.rawQuery(sql.toString(), argsList.toArray(new String[0]))) {
            while (c.moveToNext()) {
                allMilestones.add(new MilestoneRecord(
                        c.getInt(c.getColumnIndexOrThrow("id")),
                        c.getInt(c.getColumnIndexOrThrow("project_id")),
                        c.getString(c.getColumnIndexOrThrow("project_name")),
                        c.isNull(c.getColumnIndexOrThrow("group_id")) ? -1 : c.getInt(c.getColumnIndexOrThrow("group_id")),
                        c.getString(c.getColumnIndexOrThrow("group_name")),
                        c.getString(c.getColumnIndexOrThrow("title")),
                        c.getString(c.getColumnIndexOrThrow("description")),
                        c.getString(c.getColumnIndexOrThrow("due_date")),
                        c.getInt(c.getColumnIndexOrThrow("completion_pct")),
                        c.getString(c.getColumnIndexOrThrow("status")),
                        c.getInt(c.getColumnIndexOrThrow("sort_order"))
                ));
            }
        } catch (Exception e) {
            Toast.makeText(this, "Failed to load milestones", Toast.LENGTH_SHORT).show();
        }
    }

    private void applyFilters() {
        displayedMilestones.clear();
        for (MilestoneRecord item : allMilestones) {
            boolean matchesStatus = "All".equalsIgnoreCase(activeStatusFilter)
                    || activeStatusFilter.equalsIgnoreCase(item.status);
            boolean matchesQuery = TextUtils.isEmpty(activeSearchQuery)
                    || item.title.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.description.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.groupName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.projectName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.dueDate.toLowerCase(Locale.ROOT).contains(activeSearchQuery);

            if (matchesStatus && matchesQuery) {
                displayedMilestones.add(item);
            }
        }

        if (tvTchMilestonesCountBadge != null) {
            String label = "All".equalsIgnoreCase(activeStatusFilter)
                    ? displayedMilestones.size() + " All"
                    : displayedMilestones.size() + " " + activeStatusFilter;
            tvTchMilestonesCountBadge.setText(label);
        }

        if (adapter != null) {
            adapter.notifyDataSetChanged();
        }
    }

    private void updateMilestoneProgressAndStatus(MilestoneRecord item, int newPct, String newStatus) {
        if (metaDbHelper == null) return;
        int clampedPct = Math.max(0, Math.min(100, newPct));
        String resolvedStatus = !TextUtils.isEmpty(newStatus) ? newStatus : item.status;
        if ("Completed".equalsIgnoreCase(resolvedStatus) && clampedPct < 100) {
            clampedPct = 100;
        }

        ContentValues cv = new ContentValues();
        cv.put("completion_pct", clampedPct);
        cv.put("status", resolvedStatus);
        metaDbHelper.getWritableDatabase()
                .update("project_milestones", cv, "id = ?", new String[]{String.valueOf(item.id)});

        if (item.groupId >= 0) {
            String now = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());
            String actor = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
            metaDbHelper.insertChatMessage(
                    item.groupId,
                    currentUserId,
                    actor,
                    "system",
                    "Milestone [" + item.title + "] updated to " + resolvedStatus + " (" + clampedPct + "%)",
                    null,
                    now
            );
        }

        reloadMilestonesAndList();
        Toast.makeText(this, item.title + " -> " + resolvedStatus + " (" + clampedPct + "%)", Toast.LENGTH_SHORT).show();
    }

    private void showUpdateMilestoneDialog(MilestoneRecord item) {
        int pad = (int) (16 * getResources().getDisplayMetrics().density);
        LinearLayout form = new LinearLayout(this);
        form.setOrientation(LinearLayout.VERTICAL);
        form.setPadding(pad, pad, pad, pad);

        Spinner spStatus = new Spinner(this);
        ArrayAdapter<String> stAdapter = new ArrayAdapter<>(
                this, android.R.layout.simple_spinner_item, MILESTONE_STATUSES
        );
        stAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spStatus.setAdapter(stAdapter);
        for (int i = 0; i < MILESTONE_STATUSES.length; i++) {
            if (MILESTONE_STATUSES[i].equalsIgnoreCase(item.status)) {
                spStatus.setSelection(i);
                break;
            }
        }

        EditText etPct = new EditText(this);
        etPct.setHint("Completion % (0 - 100)");
        etPct.setInputType(android.text.InputType.TYPE_CLASS_NUMBER);
        etPct.setText(String.valueOf(item.completionPct));

        form.addView(spStatus);
        form.addView(etPct);

        new AlertDialog.Builder(this)
                .setTitle("Update · " + item.title)
                .setView(form)
                .setPositiveButton("Save", (d, w) -> {
                    String chosenStatus = (String) spStatus.getSelectedItem();
                    int pct = item.completionPct;
                    try {
                        pct = Integer.parseInt(etPct.getText().toString().trim());
                    } catch (NumberFormatException ignored) {
                    }
                    updateMilestoneProgressAndStatus(item, pct, chosenStatus);
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void showAddMilestoneDialog() {
        if (metaDbHelper == null) return;

        List<ProjectOption> selectableProjects = new ArrayList<>();
        for (ProjectOption opt : projectOptions) {
            if (opt.id >= 0) selectableProjects.add(opt);
        }
        if (selectableProjects.isEmpty()) {
            Toast.makeText(this, "No supervised project available", Toast.LENGTH_SHORT).show();
            return;
        }

        int pad = (int) (16 * getResources().getDisplayMetrics().density);
        LinearLayout form = new LinearLayout(this);
        form.setOrientation(LinearLayout.VERTICAL);
        form.setPadding(pad, pad, pad, pad);

        Spinner spProj = new Spinner(this);
        List<String> projNames = new ArrayList<>();
        int defaultIdx = 0;
        for (int i = 0; i < selectableProjects.size(); i++) {
            projNames.add(selectableProjects.get(i).name);
            if (selectableProjects.get(i).id == selectedProjectId) defaultIdx = i;
        }
        ArrayAdapter<String> pAdapter = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, projNames);
        pAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spProj.setAdapter(pAdapter);
        spProj.setSelection(defaultIdx);

        Spinner spGroup = new Spinner(this);
        loadGroupsForProject(selectableProjects.get(defaultIdx).id);
        List<String> groupNames = new ArrayList<>();
        for (GroupOption g : groupOptions) groupNames.add(g.name);
        ArrayAdapter<String> gAdapter = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, groupNames);
        gAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spGroup.setAdapter(gAdapter);

        spProj.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
            @Override
            public void onItemSelected(AdapterView<?> parent, View view, int pos, long id) {
                loadGroupsForProject(selectableProjects.get(pos).id);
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
        etTitle.setHint("Milestone Title (e.g. M5: Final Presentation)");
        etTitle.setSingleLine(true);

        EditText etDesc = new EditText(this);
        etDesc.setHint("Description / Deliverables");

        EditText etDue = new EditText(this);
        etDue.setHint("Due Date (YYYY-MM-DD, e.g. 2027-01-15)");
        etDue.setSingleLine(true);

        form.addView(spProj);
        form.addView(spGroup);
        form.addView(etTitle);
        form.addView(etDesc);
        form.addView(etDue);

        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle("Create Milestone")
                .setView(form)
                .setPositiveButton("Create", null)
                .setNegativeButton("Cancel", null)
                .create();

        dialog.setOnShowListener(d -> dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String title = etTitle.getText().toString().trim();
            if (TextUtils.isEmpty(title)) {
                etTitle.setError("Milestone title is required");
                etTitle.requestFocus();
                return;
            }
            ProjectOption chosenProj = selectableProjects.get(Math.max(0, spProj.getSelectedItemPosition()));
            Integer chosenGroupId = null;
            if (spGroup.getSelectedItemPosition() >= 0 && spGroup.getSelectedItemPosition() < groupOptions.size()) {
                int gid = groupOptions.get(spGroup.getSelectedItemPosition()).id;
                if (gid >= 0) chosenGroupId = gid;
            }
            String desc = etDesc.getText().toString().trim();
            String due = etDue.getText().toString().trim();
            int nextOrder = allMilestones.size() + 1;

            long rowId = metaDbHelper.insertMilestone(
                    chosenProj.id,
                    chosenGroupId,
                    title,
                    TextUtils.isEmpty(desc) ? null : desc,
                    TextUtils.isEmpty(due) ? null : due,
                    0,
                    "Pending",
                    nextOrder
            );
            if (rowId > 0) {
                persistSelectedProject(chosenProj.id);
                reloadMilestonesAndList();
                dialog.dismiss();
                Toast.makeText(this, "Milestone created", Toast.LENGTH_SHORT).show();
            } else {
                Toast.makeText(this, "Failed to create milestone", Toast.LENGTH_SHORT).show();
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

    private static class MilestoneRecord {
        final int id;
        final int projectId;
        final String projectName;
        final int groupId;
        final String groupName;
        final String title;
        final String description;
        final String dueDate;
        final int completionPct;
        final String status;
        final int sortOrder;

        MilestoneRecord(int id, int projectId, String projectName, int groupId, String groupName,
                        String title, String description, String dueDate, int completionPct,
                        String status, int sortOrder) {
            this.id = id;
            this.projectId = projectId;
            this.projectName = projectName;
            this.groupId = groupId;
            this.groupName = groupName;
            this.title = title;
            this.description = description;
            this.dueDate = dueDate;
            this.completionPct = Math.max(0, Math.min(100, completionPct));
            this.status = status;
            this.sortOrder = sortOrder;
        }
    }

    private class TeacherMilestoneAdapter extends BaseAdapter {

        @Override
        public int getCount() {
            return displayedMilestones.size();
        }

        @Override
        public MilestoneRecord getItem(int position) {
            return displayedMilestones.get(position);
        }

        @Override
        public long getItemId(int position) {
            return displayedMilestones.get(position).id;
        }

        @Override
        public View getView(int position, View convertView, ViewGroup parent) {
            View row = convertView;
            if (row == null) {
                row = LayoutInflater.from(parent.getContext())
                        .inflate(R.layout.item_teacher_milestone, parent, false);
            }

            MilestoneRecord item = getItem(position);

            TextView tvTitle = row.findViewById(R.id.tvTchMsTitle);
            TextView tvStatus = row.findViewById(R.id.tvTchMsStatus);
            TextView tvDesc = row.findViewById(R.id.tvTchMsDescription);
            TextView tvMeta = row.findViewById(R.id.tvTchMsProjectTeamDue);
            ProgressBar pbProg = row.findViewById(R.id.pbTchMsProgress);
            TextView tvPct = row.findViewById(R.id.tvTchMsPct);
            Button btnComplete = row.findViewById(R.id.btnTchMsComplete);
            Button btnOverdue = row.findViewById(R.id.btnTchMsOverdue);
            Button btnUpdate = row.findViewById(R.id.btnTchMsUpdate);

            if (tvTitle != null) tvTitle.setText(item.title);
            if (tvStatus != null) {
                tvStatus.setText(item.status);
                if ("Completed".equalsIgnoreCase(item.status)) {
                    tvStatus.setBackgroundColor(Color.parseColor("#DCFCE7"));
                    tvStatus.setTextColor(Color.parseColor("#166534"));
                } else if ("Overdue".equalsIgnoreCase(item.status)) {
                    tvStatus.setBackgroundColor(Color.parseColor("#FEE2E2"));
                    tvStatus.setTextColor(Color.parseColor("#991B1B"));
                } else if ("In Progress".equalsIgnoreCase(item.status)) {
                    tvStatus.setBackgroundColor(Color.parseColor("#E0F2FE"));
                    tvStatus.setTextColor(Color.parseColor("#004C99"));
                } else {
                    tvStatus.setBackgroundColor(Color.parseColor("#FEF3C7"));
                    tvStatus.setTextColor(Color.parseColor("#B45309"));
                }
            }
            if (tvDesc != null) {
                tvDesc.setText(!TextUtils.isEmpty(item.description) ? item.description : "No milestone description.");
            }
            if (tvMeta != null) {
                String duePart = !TextUtils.isEmpty(item.dueDate) ? " · Due: " + item.dueDate : "";
                tvMeta.setText("Project: " + item.projectName + " · " + item.groupName + duePart);
            }
            if (pbProg != null) pbProg.setProgress(item.completionPct);
            if (tvPct != null) tvPct.setText(item.completionPct + "%");

            if (btnComplete != null) {
                btnComplete.setOnClickListener(v -> {
                    persistSelectedProject(item.projectId);
                    updateMilestoneProgressAndStatus(item, 100, "Completed");
                });
            }
            if (btnOverdue != null) {
                btnOverdue.setOnClickListener(v -> {
                    persistSelectedProject(item.projectId);
                    updateMilestoneProgressAndStatus(item, item.completionPct, "Overdue");
                });
            }
            if (btnUpdate != null) {
                btnUpdate.setOnClickListener(v -> {
                    persistSelectedProject(item.projectId);
                    showUpdateMilestoneDialog(item);
                });
            }

            return row;
        }
    }
}
