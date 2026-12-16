package com.example.teambox_alpha;

import android.app.AlertDialog;
import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.os.Bundle;
import android.text.Editable;
import android.text.TextUtils;
import android.text.TextWatcher;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.ArrayAdapter;
import android.widget.BaseAdapter;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ListView;
import android.widget.ProgressBar;
import android.widget.Spinner;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import com.google.android.material.floatingactionbutton.FloatingActionButton;

import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

public class StuTeamsActivity extends AppCompatActivity {

    public static final String EXTRA_GROUP_ID = "group_id";

    private TeamBoxMetaDBhelper metaDbHelper;

    private int currentUserId = -1;
    private int currentStudentId = -1;
    private int currentTwoFaEnabled = 1;
    private int selectedProjectId = -1;
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private String currentAvatarUrl = "";

    private EditText etSearchTeam;
    private ListView lvStudentTeams;
    private LinearLayout layoutEmptyTeams;
    private ProgressBar progressTeams;
    private FloatingActionButton fabCreateOrJoinTeam;

    private String activeSearchQuery = "";
    private final List<StudentTeamItem> allTeams = new ArrayList<>();
    private final List<StudentTeamItem> displayedTeams = new ArrayList<>();
    private TeamListAdapter teamAdapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_stu_teams);

        View rootView = findViewById(R.id.frameMyTeamsRoot);
        if (rootView != null) {
            ViewCompat.setOnApplyWindowInsetsListener(rootView, (v, insets) -> {
                Insets systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
                v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom);
                return insets;
            });
        }

        metaDbHelper = new TeamBoxMetaDBhelper(this);
        loadSessionExtras(getIntent());
        resolveStudentIdIfNeeded();
        initViews();
        setupListeners();
        loadTeamsFromDb();
        applySearchFilter();
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (metaDbHelper != null) {
            resolveStudentIdIfNeeded();
            loadTeamsFromDb();
            applySearchFilter();
        }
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
        etSearchTeam = findViewById(R.id.etSearchTeam);
        lvStudentTeams = findViewById(R.id.lvStudentTeams);
        layoutEmptyTeams = findViewById(R.id.layoutEmptyTeams);
        progressTeams = findViewById(R.id.progressTeams);
        fabCreateOrJoinTeam = findViewById(R.id.fabCreateOrJoinTeam);

        teamAdapter = new TeamListAdapter();
        if (lvStudentTeams != null) {
            lvStudentTeams.setAdapter(teamAdapter);
            if (layoutEmptyTeams != null) {
                lvStudentTeams.setEmptyView(layoutEmptyTeams);
            }
        }
    }

    private void setupListeners() {
        if (etSearchTeam != null) {
            etSearchTeam.addTextChangedListener(new TextWatcher() {
                @Override
                public void beforeTextChanged(CharSequence s, int start, int count, int after) {
                }

                @Override
                public void onTextChanged(CharSequence s, int start, int before, int count) {
                    activeSearchQuery = s != null ? s.toString().trim().toLowerCase(Locale.ROOT) : "";
                    applySearchFilter();
                }

                @Override
                public void afterTextChanged(Editable s) {
                }
            });
        }

        if (lvStudentTeams != null) {
            lvStudentTeams.setOnItemClickListener((parent, view, position, id) -> {
                if (position < 0 || position >= displayedTeams.size()) return;
                StudentTeamItem selectedTeam = displayedTeams.get(position);
                selectedProjectId = selectedTeam.projectId;

                getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE)
                        .edit()
                        .putInt(StuHomeActivity.EXTRA_PROJECT_ID, selectedProjectId)
                        .putInt(EXTRA_GROUP_ID, selectedTeam.groupId)
                        .apply();

                navigateBackToHome(selectedTeam);
            });
        }

        if (fabCreateOrJoinTeam != null) {
            fabCreateOrJoinTeam.setOnClickListener(v -> showCreateTeamDialog());
        }
    }

    private void loadTeamsFromDb() {
        allTeams.clear();
        if (metaDbHelper == null) return;

        if (progressTeams != null) {
            progressTeams.setVisibility(View.VISIBLE);
        }

        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        String sql;
        String[] args;

        if (currentStudentId >= 0) {
            sql = "SELECT g.id AS group_id, " +
                    "g.project_id AS project_id, " +
                    "COALESCE(g.name, '') AS team_name, " +
                    "COALESCE(g.status, 'Executing') AS team_status, " +
                    "COALESCE(p.name, '') AS project_name, " +
                    "COALESCE(gm.role, 'member') AS member_role, " +
                    "COALESCE(g.max_members, p.default_max_members, 4) AS max_members, " +
                    "COALESCE(p.progress, 0) AS progress, " +
                    "(SELECT COUNT(*) FROM group_members gm2 WHERE gm2.group_id = g.id) AS member_count " +
                    "FROM group_members gm " +
                    "INNER JOIN \"groups\" g ON g.id = gm.group_id " +
                    "INNER JOIN projects p ON p.id = g.project_id " +
                    "WHERE gm.student_id = ? " +
                    "ORDER BY g.id DESC";
            args = new String[]{String.valueOf(currentStudentId)};
        } else {
            sql = "SELECT g.id AS group_id, " +
                    "g.project_id AS project_id, " +
                    "COALESCE(g.name, '') AS team_name, " +
                    "COALESCE(g.status, 'Executing') AS team_status, " +
                    "COALESCE(p.name, '') AS project_name, " +
                    "'member' AS member_role, " +
                    "COALESCE(g.max_members, p.default_max_members, 4) AS max_members, " +
                    "COALESCE(p.progress, 0) AS progress, " +
                    "(SELECT COUNT(*) FROM group_members gm2 WHERE gm2.group_id = g.id) AS member_count " +
                    "FROM \"groups\" g " +
                    "INNER JOIN projects p ON p.id = g.project_id " +
                    "ORDER BY g.id DESC";
            args = null;
        }

        try (Cursor cursor = db.rawQuery(sql, args)) {
            while (cursor.moveToNext()) {
                int groupId = cursor.getInt(cursor.getColumnIndexOrThrow("group_id"));
                int projectId = cursor.getInt(cursor.getColumnIndexOrThrow("project_id"));
                String teamName = cursor.getString(cursor.getColumnIndexOrThrow("team_name"));
                String teamStatus = cursor.getString(cursor.getColumnIndexOrThrow("team_status"));
                String projectName = cursor.getString(cursor.getColumnIndexOrThrow("project_name"));
                String role = cursor.getString(cursor.getColumnIndexOrThrow("member_role"));
                int memberCount = cursor.getInt(cursor.getColumnIndexOrThrow("member_count"));
                int maxMembers = cursor.getInt(cursor.getColumnIndexOrThrow("max_members"));
                int progress = cursor.getInt(cursor.getColumnIndexOrThrow("progress"));

                allTeams.add(new StudentTeamItem(
                        groupId, projectId, teamName, teamStatus, projectName,
                        role, memberCount, maxMembers, progress
                ));
            }
        } catch (Exception e) {
            Toast.makeText(this, "Failed to load teams", Toast.LENGTH_SHORT).show();
        } finally {
            if (progressTeams != null) {
                progressTeams.setVisibility(View.GONE);
            }
        }
    }

    private void applySearchFilter() {
        displayedTeams.clear();
        for (StudentTeamItem item : allTeams) {
            boolean matches = TextUtils.isEmpty(activeSearchQuery)
                    || item.teamName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.projectName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.teamStatus.toLowerCase(Locale.ROOT).contains(activeSearchQuery);
            if (matches) {
                displayedTeams.add(item);
            }
        }

        if (teamAdapter != null) {
            teamAdapter.notifyDataSetChanged();
        }
    }

    private void showCreateTeamDialog() {
        if (metaDbHelper == null || currentStudentId < 0) {
            Toast.makeText(this, "Student session not found", Toast.LENGTH_SHORT).show();
            return;
        }

        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        List<Integer> projectIds = new ArrayList<>();
        List<String> projectNames = new ArrayList<>();
        try (Cursor c = db.rawQuery("SELECT id, name FROM projects ORDER BY id DESC", null)) {
            while (c.moveToNext()) {
                projectIds.add(c.getInt(0));
                projectNames.add(c.getString(1));
            }
        }

        if (projectIds.isEmpty()) {
            Toast.makeText(this, "Please create a project first", Toast.LENGTH_SHORT).show();
            return;
        }

        LinearLayout container = new LinearLayout(this);
        container.setOrientation(LinearLayout.VERTICAL);
        int pad = (int) (16 * getResources().getDisplayMetrics().density);
        container.setPadding(pad, pad, pad, pad);

        Spinner spTargetProject = new Spinner(this);
        ArrayAdapter<String> spAdapter = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, projectNames);
        spAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spTargetProject.setAdapter(spAdapter);

        EditText etTeamName = new EditText(this);
        etTeamName.setHint("Team Name (e.g. Team 07)");
        etTeamName.setSingleLine(true);

        EditText etTopic = new EditText(this);
        etTopic.setHint("Team Topic / Focus");
        etTopic.setSingleLine(true);

        container.addView(spTargetProject);
        container.addView(etTeamName);
        container.addView(etTopic);

        new AlertDialog.Builder(this)
                .setTitle("Create New Team")
                .setView(container)
                .setPositiveButton("Create", (dialog, which) -> {
                    String teamName = etTeamName.getText().toString().trim();
                    String topic = etTopic.getText().toString().trim();
                    if (TextUtils.isEmpty(teamName)) {
                        Toast.makeText(this, "Team name is required", Toast.LENGTH_SHORT).show();
                        return;
                    }
                    int pos = spTargetProject.getSelectedItemPosition();
                    int chosenProjId = projectIds.get(Math.max(0, pos));

                    long newGroupId = metaDbHelper.insertGroup(
                            chosenProjId, 1, teamName, topic, "team",
                            currentStudentId, currentStudentId, 4, "Executing"
                    );
                    if (newGroupId > 0) {
                        try {
                            metaDbHelper.insertGroupMember((int) newGroupId, currentStudentId, "leader");
                        } catch (Exception ignored) {
                        }
                        loadTeamsFromDb();
                        applySearchFilter();
                        Toast.makeText(this, "Team created", Toast.LENGTH_SHORT).show();
                    } else {
                        Toast.makeText(this, "Failed to create team", Toast.LENGTH_SHORT).show();
                    }
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void navigateBackToHome(StudentTeamItem selectedTeam) {
        Intent intent = new Intent(StuTeamsActivity.this, StuHomeActivity.class);
        intent.putExtra(LoginActivity.KEY_USER_ID, currentUserId);
        intent.putExtra(LoginActivity.KEY_USER_USERNAME, currentUsername);
        intent.putExtra(LoginActivity.KEY_USER_EMAIL, currentEmail);
        intent.putExtra(LoginActivity.KEY_USER_ROLE, currentRole);
        intent.putExtra(LoginActivity.KEY_USER_AVATAR_URL, currentAvatarUrl);
        intent.putExtra(LoginActivity.KEY_TWO_FA_ENABLED, currentTwoFaEnabled);
        intent.putExtra(VerifyActivity.EXTRA_STUDENT_ID, currentStudentId);
        intent.putExtra(StuHomeActivity.EXTRA_PROJECT_ID, selectedTeam.projectId);
        intent.putExtra(EXTRA_GROUP_ID, selectedTeam.groupId);
        intent.addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP);
        startActivity(intent);
        finish();
    }

    private static class StudentTeamItem {
        final int groupId;
        final int projectId;
        final String teamName;
        final String teamStatus;
        final String projectName;
        final String role;
        final int memberCount;
        final int maxMembers;
        final int progress;

        StudentTeamItem(int groupId, int projectId, String teamName, String teamStatus,
                        String projectName, String role, int memberCount, int maxMembers, int progress) {
            this.groupId = groupId;
            this.projectId = projectId;
            this.teamName = teamName;
            this.teamStatus = teamStatus;
            this.projectName = projectName;
            this.role = role;
            this.memberCount = memberCount;
            this.maxMembers = maxMembers;
            this.progress = Math.max(0, Math.min(100, progress));
        }
    }

    private class TeamListAdapter extends BaseAdapter {

        @Override
        public int getCount() {
            return displayedTeams.size();
        }

        @Override
        public StudentTeamItem getItem(int position) {
            return displayedTeams.get(position);
        }

        @Override
        public long getItemId(int position) {
            return displayedTeams.get(position).groupId;
        }

        @Override
        public View getView(int position, View convertView, ViewGroup parent) {
            View rowView = convertView;
            if (rowView == null) {
                rowView = LayoutInflater.from(parent.getContext())
                        .inflate(R.layout.item_student_team, parent, false);
            }

            StudentTeamItem item = getItem(position);

            TextView tvTeamName = rowView.findViewById(R.id.tvTeamName);
            TextView tvTeamStatus = rowView.findViewById(R.id.tvTeamStatus);
            TextView tvTeamProjectName = rowView.findViewById(R.id.tvTeamProjectName);
            TextView tvMemberRole = rowView.findViewById(R.id.tvMemberRole);
            TextView tvMemberCount = rowView.findViewById(R.id.tvMemberCount);
            ProgressBar pbTeamProgress = rowView.findViewById(R.id.pbTeamProgress);

            if (tvTeamName != null) {
                tvTeamName.setText(item.teamName);
            }
            if (tvTeamStatus != null) {
                tvTeamStatus.setText(item.teamStatus);
            }
            if (tvTeamProjectName != null) {
                tvTeamProjectName.setText("Project: " + item.projectName);
            }
            if (tvMemberRole != null) {
                tvMemberRole.setText("Role: " + item.role);
            }
            if (tvMemberCount != null) {
                tvMemberCount.setText("Members: " + item.memberCount + " / " + item.maxMembers);
            }
            if (pbTeamProgress != null) {
                pbTeamProgress.setProgress(item.progress);
            }

            return rowView;
        }
    }
}
