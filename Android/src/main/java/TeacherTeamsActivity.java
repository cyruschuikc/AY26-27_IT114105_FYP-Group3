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

public class TeacherTeamsActivity extends AppCompatActivity {

    private static final String[] TEAM_STATUSES = {
            "Active", "Recruiting", "Completed"
    };

    private TeamBoxMetaDBhelper metaDbHelper;

    private int currentUserId = -1;
    private int currentTeacherId = -1;
    private int currentTwoFaEnabled = 1;
    private boolean isRootMode = false;
    private String rootTargetPortal = LoginActivity.PORTAL_TEACHER;
    private int selectedProjectId = -1;
    private int projectFilterId = -1; // -1 代表 All Supervised Projects
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private String currentAvatarUrl = "";

    private TextView tvTchTeamsScope;
    private TextView tvTchTeamsCountBadge;
    private Spinner spTchTeamsProjectFilter;
    private EditText etTchSearchTeam;
    private Button btnTchTeamFilterAll;
    private Button btnTchTeamFilterActive;
    private Button btnTchTeamFilterRecruiting;
    private Button btnTchTeamFilterCompleted;
    private ListView lvTeacherTeams;
    private LinearLayout llTchTeamsEmpty;
    private FloatingActionButton fabTchNewTeam;

    private String activeStatusFilter = "All";
    private String activeSearchQuery = "";

    private final List<ProjectOption> projectOptions = new ArrayList<>();
    private final List<TeacherTeamRecord> allTeams = new ArrayList<>();
    private final List<TeacherTeamRecord> displayedTeams = new ArrayList<>();
    private TeacherTeamAdapter adapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_teacher_teams);

        View rootView = findViewById(R.id.flTeacherTeamsRoot);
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
        reloadTeamsAndList();
    }

    @Override
    protected void onNewIntent(@NonNull Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        loadSessionExtras(intent);
        resolveTeacherIdIfNeeded();
        if (tvTchTeamsScope != null) {
            String actor = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
            tvTchTeamsScope.setText(actor + (isRootMode ? " [ROOT]" : "") + " · Teams · Members · Progress");
        }
        loadProjectFilterOptions();
        reloadTeamsAndList();
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (metaDbHelper != null) {
            resolveTeacherIdIfNeeded();
            reloadTeamsAndList();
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
        tvTchTeamsScope = findViewById(R.id.tvTchTeamsScope);
        tvTchTeamsCountBadge = findViewById(R.id.tvTchTeamsCountBadge);
        spTchTeamsProjectFilter = findViewById(R.id.spTchTeamsProjectFilter);
        etTchSearchTeam = findViewById(R.id.etTchSearchTeam);
        btnTchTeamFilterAll = findViewById(R.id.btnTchTeamFilterAll);
        btnTchTeamFilterActive = findViewById(R.id.btnTchTeamFilterActive);
        btnTchTeamFilterRecruiting = findViewById(R.id.btnTchTeamFilterRecruiting);
        btnTchTeamFilterCompleted = findViewById(R.id.btnTchTeamFilterCompleted);
        lvTeacherTeams = findViewById(R.id.lvTeacherTeams);
        llTchTeamsEmpty = findViewById(R.id.llTchTeamsEmpty);
        fabTchNewTeam = findViewById(R.id.fabTchNewTeam);

        if (tvTchTeamsScope != null) {
            String actor = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
            tvTchTeamsScope.setText(actor + (isRootMode ? " [ROOT]" : "") + " · Teams · Members · Progress");
        }

        adapter = new TeacherTeamAdapter();
        if (lvTeacherTeams != null) {
            lvTeacherTeams.setAdapter(adapter);
            if (llTchTeamsEmpty != null) {
                lvTeacherTeams.setEmptyView(llTchTeamsEmpty);
            }
        }
    }

    private void setupListeners() {
        if (spTchTeamsProjectFilter != null) {
            spTchTeamsProjectFilter.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
                @Override
                public void onItemSelected(AdapterView<?> parent, View view, int position, long id) {
                    if (position >= 0 && position < projectOptions.size()) {
                        int chosenId = projectOptions.get(position).id;
                        projectFilterId = chosenId;
                        if (chosenId >= 0) {
                            persistSelectedProject(chosenId);
                        }
                        reloadTeamsAndList();
                    }
                }

                @Override
                public void onNothingSelected(AdapterView<?> parent) {
                }
            });
        }

        if (btnTchTeamFilterAll != null) {
            btnTchTeamFilterAll.setOnClickListener(v -> {
                activeStatusFilter = "All";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchTeamFilterActive != null) {
            btnTchTeamFilterActive.setOnClickListener(v -> {
                activeStatusFilter = "Active";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchTeamFilterRecruiting != null) {
            btnTchTeamFilterRecruiting.setOnClickListener(v -> {
                activeStatusFilter = "Recruiting";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchTeamFilterCompleted != null) {
            btnTchTeamFilterCompleted.setOnClickListener(v -> {
                activeStatusFilter = "Completed";
                updateFilterStyles();
                applyFilters();
            });
        }

        if (etTchSearchTeam != null) {
            etTchSearchTeam.addTextChangedListener(new TextWatcher() {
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

        if (lvTeacherTeams != null) {
            lvTeacherTeams.setOnItemClickListener((parent, view, position, id) -> {
                if (position < 0 || position >= displayedTeams.size()) return;
                TeacherTeamRecord item = displayedTeams.get(position);
                persistSelectedProject(item.projectId);
                showTeamInspectionDialog(item);
            });
        }

        if (fabTchNewTeam != null) {
            fabTchNewTeam.setOnClickListener(v -> showCreateTeamDialog());
        }

        updateFilterStyles();
    }

    private void updateFilterStyles() {
        styleFilterButton(btnTchTeamFilterAll, "All".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchTeamFilterActive, "Active".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchTeamFilterRecruiting, "Recruiting".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchTeamFilterCompleted, "Completed".equalsIgnoreCase(activeStatusFilter));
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

        if (spTchTeamsProjectFilter != null) {
            List<String> labels = new ArrayList<>();
            for (ProjectOption opt : projectOptions) {
                labels.add(opt.name);
            }
            ArrayAdapter<String> spAdapter = new ArrayAdapter<>(
                    this, android.R.layout.simple_spinner_item, labels
            );
            spAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
            spTchTeamsProjectFilter.setAdapter(spAdapter);
            spTchTeamsProjectFilter.setSelection(targetPos, false);
        }
    }

    private void reloadTeamsAndList() {
        loadTeamsFromDb();
        applyFilters();
    }

    private void loadTeamsFromDb() {
        allTeams.clear();
        if (metaDbHelper == null) return;

        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        StringBuilder sql = new StringBuilder(
                "SELECT g.id, " +
                        "g.project_id, " +
                        "COALESCE(p.name, 'Unassigned Project') AS project_name, " +
                        "COALESCE(g.name, '') AS team_name, " +
                        "COALESCE(g.status, 'Active') AS status, " +
                        "COALESCE(g.max_members, 4) AS max_members, " +
                        "COALESCE(g.progress, COALESCE(p.progress, 0)) AS progress, " +
                        "COALESCE(lu.username, 'Leader TBD') AS leader_name, " +
                        "(SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.id) AS member_count, " +
                        "(SELECT GROUP_CONCAT(COALESCE(mu.username, ms.student_number), ', ') " +
                        " FROM group_members gm " +
                        " LEFT JOIN students ms ON ms.id = gm.student_id " +
                        " LEFT JOIN users mu ON mu.id = ms.user_id " +
                        " WHERE gm.group_id = g.id) AS members_summary, " +
                        "(SELECT COUNT(*) FROM tasks t WHERE t.group_id = g.id AND t.status <> 'Completed') AS open_tasks, " +
                        "(SELECT COUNT(*) FROM tasks t WHERE t.group_id = g.id AND t.status = 'Completed') AS done_tasks, " +
                        "(SELECT COUNT(*) FROM files f WHERE f.project_id = g.project_id AND f.review_status = 'Pending Review') AS pending_files " +
                        "FROM \"groups\" g " +
                        "LEFT JOIN projects p ON p.id = g.project_id " +
                        "LEFT JOIN students ls ON ls.id = g.leader_student_id " +
                        "LEFT JOIN users lu ON lu.id = ls.user_id " +
                        "WHERE 1=1 "
        );

        List<String> argsList = new ArrayList<>();
        if (currentTeacherId >= 0 && !isRootMode) {
            sql.append("AND p.supervisor_id = ? ");
            argsList.add(String.valueOf(currentTeacherId));
        }
        if (projectFilterId >= 0) {
            sql.append("AND g.project_id = ? ");
            argsList.add(String.valueOf(projectFilterId));
        }
        sql.append("ORDER BY g.id DESC");

        try (Cursor c = db.rawQuery(sql.toString(), argsList.toArray(new String[0]))) {
            while (c.moveToNext()) {
                allTeams.add(new TeacherTeamRecord(
                        c.getInt(c.getColumnIndexOrThrow("id")),
                        c.getInt(c.getColumnIndexOrThrow("project_id")),
                        c.getString(c.getColumnIndexOrThrow("project_name")),
                        c.getString(c.getColumnIndexOrThrow("team_name")),
                        c.getString(c.getColumnIndexOrThrow("status")),
                        c.getInt(c.getColumnIndexOrThrow("max_members")),
                        c.getInt(c.getColumnIndexOrThrow("progress")),
                        c.getString(c.getColumnIndexOrThrow("leader_name")),
                        c.getInt(c.getColumnIndexOrThrow("member_count")),
                        c.getString(c.getColumnIndexOrThrow("members_summary")),
                        c.getInt(c.getColumnIndexOrThrow("open_tasks")),
                        c.getInt(c.getColumnIndexOrThrow("done_tasks")),
                        c.getInt(c.getColumnIndexOrThrow("pending_files"))
                ));
            }
        } catch (Exception e) {
            Toast.makeText(this, "Failed to load student teams", Toast.LENGTH_SHORT).show();
        }
    }

    private void applyFilters() {
        displayedTeams.clear();
        for (TeacherTeamRecord item : allTeams) {
            boolean matchesStatus = "All".equalsIgnoreCase(activeStatusFilter)
                    || activeStatusFilter.equalsIgnoreCase(item.status);
            boolean matchesQuery = TextUtils.isEmpty(activeSearchQuery)
                    || item.teamName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.projectName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.leaderName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.membersSummary.toLowerCase(Locale.ROOT).contains(activeSearchQuery);

            if (matchesStatus && matchesQuery) {
                displayedTeams.add(item);
            }
        }

        if (tvTchTeamsCountBadge != null) {
            tvTchTeamsCountBadge.setText(displayedTeams.size() + " " + activeStatusFilter);
        }

        if (adapter != null) {
            adapter.notifyDataSetChanged();
        }
    }

    private void showTeamInspectionDialog(TeacherTeamRecord item) {
        String membersText = TextUtils.isEmpty(item.membersSummary) ? "No members assigned yet" : item.membersSummary;
        String detail = "Project: " + item.projectName + "\n"
                + "Status: " + item.status + "\n"
                + "Leader: " + item.leaderName + " · Members: " + item.memberCount + "/" + item.maxMembers + "\n"
                + "Member List: " + membersText + "\n"
                + "Progress: " + String.format(Locale.getDefault(), "%.2f%%", (double) item.progress) + "\n"
                + "Open Tasks: " + item.openTasks + " | Done: " + item.doneTasks + " | Pending Files: " + item.pendingFiles;

        new AlertDialog.Builder(this)
                .setTitle("Team: " + item.teamName)
                .setMessage(detail)
                .setPositiveButton("Focus on Home", (d, w) -> {
                    persistSelectedProject(item.projectId);
                    finish();
                })
                .setNeutralButton("Guide Team", (d, w) -> showTeamGuideDialog(item))
                .setNegativeButton("Close", null)
                .show();
    }

    private void showTeamMembersDialog(TeacherTeamRecord team) {
        if (metaDbHelper == null) return;
        SQLiteDatabase db = metaDbHelper.getReadableDatabase();

        List<String> currentMembers = new ArrayList<>();
        try (Cursor c = db.rawQuery(
                "SELECT gm.id, COALESCE(u.username, 'Student'), COALESCE(s.student_number, '') " +
                        "FROM group_members gm " +
                        "LEFT JOIN students s ON s.id = gm.student_id " +
                        "LEFT JOIN users u ON u.id = s.user_id " +
                        "WHERE gm.group_id = ? ORDER BY gm.id ASC",
                new String[]{String.valueOf(team.id)}
        )) {
            while (c.moveToNext()) {
                String stuNo = c.getString(2);
                currentMembers.add(c.getString(1) + (!TextUtils.isEmpty(stuNo) ? " (" + stuNo + ")" : ""));
            }
        }

        String summary = currentMembers.isEmpty()
                ? "Current Members: None"
                : "Current Members (" + currentMembers.size() + "/" + team.maxMembers + "):\n• "
                + TextUtils.join("\n• ", currentMembers);

        new AlertDialog.Builder(this)
                .setTitle("Members · " + team.teamName)
                .setMessage(summary)
                .setPositiveButton("Add Student", (d, w) -> showAddStudentToTeamDialog(team))
                .setNegativeButton("Close", null)
                .show();
    }

    private void showAddStudentToTeamDialog(TeacherTeamRecord team) {
        if (metaDbHelper == null) return;
        SQLiteDatabase db = metaDbHelper.getReadableDatabase();

        List<Integer> studentIds = new ArrayList<>();
        List<String> studentLabels = new ArrayList<>();
        try (Cursor c = db.rawQuery(
                "SELECT s.id, COALESCE(u.username, 'Student'), COALESCE(s.student_number, '') " +
                        "FROM students s " +
                        "LEFT JOIN users u ON u.id = s.user_id " +
                        "WHERE s.id NOT IN (SELECT student_id FROM group_members WHERE group_id = ?) " +
                        "ORDER BY s.id ASC",
                new String[]{String.valueOf(team.id)}
        )) {
            while (c.moveToNext()) {
                studentIds.add(c.getInt(0));
                String stuNo = c.getString(2);
                studentLabels.add(c.getString(1) + (!TextUtils.isEmpty(stuNo) ? " (" + stuNo + ")" : ""));
            }
        }

        if (studentIds.isEmpty()) {
            Toast.makeText(this, "All registered students are already in this team", Toast.LENGTH_SHORT).show();
            return;
        }

        Spinner spStudent = new Spinner(this);
        ArrayAdapter<String> stuAdapter = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, studentLabels);
        stuAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spStudent.setAdapter(stuAdapter);

        new AlertDialog.Builder(this)
                .setTitle("Add Member · " + team.teamName)
                .setView(spStudent)
                .setPositiveButton("Add", (d, w) -> {
                    int pos = Math.max(0, spStudent.getSelectedItemPosition());
                    ContentValues cv = new ContentValues();
                    cv.put("group_id", team.id);
                    cv.put("student_id", studentIds.get(pos));
                    cv.put("role_in_group", "Member");
                    long rowId = metaDbHelper.getWritableDatabase().insert("group_members", null, cv);
                    if (rowId > 0) {
                        reloadTeamsAndList();
                        Toast.makeText(this, "Student added to team", Toast.LENGTH_SHORT).show();
                    } else {
                        Toast.makeText(this, "Failed to add student", Toast.LENGTH_SHORT).show();
                    }
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void showAssignTeamTaskDialog(TeacherTeamRecord team) {
        if (metaDbHelper == null) return;

        int pad = (int) (16 * getResources().getDisplayMetrics().density);
        LinearLayout form = new LinearLayout(this);
        form.setOrientation(LinearLayout.VERTICAL);
        form.setPadding(pad, pad, pad, pad);

        EditText etTitle = new EditText(this);
        etTitle.setHint("Task Title for " + team.teamName);
        etTitle.setSingleLine(true);

        EditText etDesc = new EditText(this);
        etDesc.setHint("Supervisor task instructions");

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
        form.addView(spPriority);
        form.addView(etDueDate);

        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle("Assign Task · " + team.teamName)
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
            String priority = (String) spPriority.getSelectedItem();
            String dueDate = etDueDate.getText().toString().trim();

            long insertedId = metaDbHelper.insertTask(
                    team.projectId,
                    team.id,
                    -1,
                    title,
                    desc,
                    priority,
                    "Pending",
                    dueDate
            );
            if (insertedId > 0) {
                dialog.dismiss();
                reloadTeamsAndList();
                Toast.makeText(this, "Team task assigned", Toast.LENGTH_SHORT).show();
            } else {
                Toast.makeText(this, "Failed to assign task", Toast.LENGTH_SHORT).show();
            }
        }));

        dialog.show();
    }

    private void showTeamGuideDialog(TeacherTeamRecord team) {
        if (metaDbHelper == null) return;

        int pad = (int) (16 * getResources().getDisplayMetrics().density);
        LinearLayout form = new LinearLayout(this);
        form.setOrientation(LinearLayout.VERTICAL);
        form.setPadding(pad, pad, pad, pad);

        Spinner spStatus = new Spinner(this);
        ArrayAdapter<String> stAdapter = new ArrayAdapter<>(
                this, android.R.layout.simple_spinner_item, TEAM_STATUSES
        );
        stAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spStatus.setAdapter(stAdapter);
        for (int i = 0; i < TEAM_STATUSES.length; i++) {
            if (TEAM_STATUSES[i].equalsIgnoreCase(team.status)) {
                spStatus.setSelection(i);
                break;
            }
        }

        EditText etNote = new EditText(this);
        etNote.setHint("Supervisor guidance note for this team (optional)");

        form.addView(spStatus);
        form.addView(etNote);

        new AlertDialog.Builder(this)
                .setTitle("Guide · " + team.teamName)
                .setView(form)
                .setPositiveButton("Save", (d, w) -> {
                    String newStatus = (String) spStatus.getSelectedItem();
                    ContentValues cv = new ContentValues();
                    cv.put("status", newStatus);
                    metaDbHelper.getWritableDatabase()
                            .update("\"groups\"", cv, "id = ?", new String[]{String.valueOf(team.id)});

                    String note = etNote.getText().toString().trim();
                    if (!TextUtils.isEmpty(note)) {
                        String now = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());
                        String sender = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
                        metaDbHelper.insertChatMessage(
                                team.id,
                                currentUserId,
                                sender,
                                "system",
                                "Supervisor Guidance (" + team.teamName + "): " + note,
                                null,
                                now
                        );
                    }

                    reloadTeamsAndList();
                    Toast.makeText(this, "Team updated", Toast.LENGTH_SHORT).show();
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void showCreateTeamDialog() {
        if (metaDbHelper == null) return;

        List<ProjectOption> selectableProjects = new ArrayList<>();
        for (ProjectOption opt : projectOptions) {
            if (opt.id >= 0) {
                selectableProjects.add(opt);
            }
        }
        if (selectableProjects.isEmpty()) {
            Toast.makeText(this, "No supervised project available to attach a team", Toast.LENGTH_SHORT).show();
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
            if (selectableProjects.get(i).id == selectedProjectId) {
                defaultIdx = i;
            }
        }
        ArrayAdapter<String> pAdapter = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, projNames);
        pAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spProj.setAdapter(pAdapter);
        spProj.setSelection(defaultIdx);

        EditText etTeamName = new EditText(this);
        etTeamName.setHint("Team Name (e.g. Team Beta)");
        etTeamName.setSingleLine(true);

        Spinner spStatus = new Spinner(this);
        ArrayAdapter<String> stAdapter = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, TEAM_STATUSES);
        stAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spStatus.setAdapter(stAdapter);

        form.addView(spProj);
        form.addView(etTeamName);
        form.addView(spStatus);

        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle("New Student Team")
                .setView(form)
                .setPositiveButton("Create", null)
                .setNegativeButton("Cancel", null)
                .create();

        dialog.setOnShowListener(d -> dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String tName = etTeamName.getText().toString().trim();
            if (TextUtils.isEmpty(tName)) {
                etTeamName.setError("Team name is required");
                etTeamName.requestFocus();
                return;
            }
            ProjectOption chosenProj = selectableProjects.get(Math.max(0, spProj.getSelectedItemPosition()));
            String status = (String) spStatus.getSelectedItem();

            ContentValues cv = new ContentValues();
            cv.put("project_id", chosenProj.id);
            cv.put("name", tName);
            cv.put("status", status);
            cv.put("max_members", 4);
            long newId = metaDbHelper.getWritableDatabase().insert("\"groups\"", null, cv);
            if (newId > 0) {
                persistSelectedProject(chosenProj.id);
                activeStatusFilter = "All";
                updateFilterStyles();
                reloadTeamsAndList();
                dialog.dismiss();
                Toast.makeText(this, "Team created", Toast.LENGTH_SHORT).show();
            } else {
                Toast.makeText(this, "Failed to create team", Toast.LENGTH_SHORT).show();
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

    private static class TeacherTeamRecord {
        final int id;
        final int projectId;
        final String projectName;
        final String teamName;
        final String status;
        final int maxMembers;
        final int progress;
        final String leaderName;
        final int memberCount;
        final String membersSummary;
        final int openTasks;
        final int doneTasks;
        final int pendingFiles;

        TeacherTeamRecord(int id, int projectId, String projectName, String teamName, String status,
                          int maxMembers, int progress, String leaderName, int memberCount,
                          String membersSummary, int openTasks, int doneTasks, int pendingFiles) {
            this.id = id;
            this.projectId = projectId;
            this.projectName = projectName;
            this.teamName = teamName;
            this.status = status;
            this.maxMembers = Math.max(1, maxMembers);
            this.progress = Math.max(0, Math.min(100, progress));
            this.leaderName = leaderName;
            this.memberCount = memberCount;
            this.membersSummary = membersSummary != null ? membersSummary : "";
            this.openTasks = openTasks;
            this.doneTasks = doneTasks;
            this.pendingFiles = pendingFiles;
        }
    }

    private class TeacherTeamAdapter extends BaseAdapter {

        @Override
        public int getCount() {
            return displayedTeams.size();
        }

        @Override
        public TeacherTeamRecord getItem(int position) {
            return displayedTeams.get(position);
        }

        @Override
        public long getItemId(int position) {
            return displayedTeams.get(position).id;
        }

        @Override
        public View getView(int position, View convertView, ViewGroup parent) {
            View row = convertView;
            if (row == null) {
                row = LayoutInflater.from(parent.getContext())
                        .inflate(R.layout.item_teacher_team, parent, false);
            }

            TeacherTeamRecord item = getItem(position);

            TextView tvName = row.findViewById(R.id.tvTchTeamName);
            TextView tvStatus = row.findViewById(R.id.tvTchTeamStatus);
            TextView tvMeta = row.findViewById(R.id.tvTchTeamMeta);
            TextView tvMembers = row.findViewById(R.id.tvTchTeamMembers);
            TextView tvCounters = row.findViewById(R.id.tvTchTeamCounters);
            TextView tvProgText = row.findViewById(R.id.tvTchTeamProgressText);
            ProgressBar pbProg = row.findViewById(R.id.pbTchTeamProgress);
            Button btnMembers = row.findViewById(R.id.btnTchTeamMembers);
            Button btnTask = row.findViewById(R.id.btnTchTeamTask);
            Button btnGuide = row.findViewById(R.id.btnTchTeamGuide);

            if (tvName != null) tvName.setText(item.teamName);
            if (tvStatus != null) tvStatus.setText(item.status);
            if (tvMeta != null) {
                tvMeta.setText("Project: " + item.projectName
                        + " · Leader: " + item.leaderName
                        + " · Members: " + item.memberCount + "/" + item.maxMembers);
            }
            if (tvMembers != null) {
                tvMembers.setText(TextUtils.isEmpty(item.membersSummary)
                        ? "Members: No members assigned yet"
                        : "Members: " + item.membersSummary);
            }
            if (tvCounters != null) {
                tvCounters.setText("Open Tasks: " + item.openTasks
                        + " · Done: " + item.doneTasks
                        + " · Pending Files: " + item.pendingFiles);
            }
            if (tvProgText != null) {
                tvProgText.setText(String.format(Locale.getDefault(), "%.2f%%", (double) item.progress));
            }
            if (pbProg != null) pbProg.setProgress(item.progress);

            if (btnMembers != null) {
                btnMembers.setOnClickListener(v -> {
                    persistSelectedProject(item.projectId);
                    showTeamMembersDialog(item);
                });
            }
            if (btnTask != null) {
                btnTask.setOnClickListener(v -> {
                    persistSelectedProject(item.projectId);
                    showAssignTeamTaskDialog(item);
                });
            }
            if (btnGuide != null) {
                btnGuide.setOnClickListener(v -> {
                    persistSelectedProject(item.projectId);
                    showTeamGuideDialog(item);
                });
            }

            return row;
        }
    }
}
