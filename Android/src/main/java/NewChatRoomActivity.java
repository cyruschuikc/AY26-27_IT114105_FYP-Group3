package com.example.teambox_alpha;

import android.content.ContentValues;
import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.os.Bundle;
import android.text.TextUtils;
import android.util.SparseBooleanArray;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.ArrayAdapter;
import android.widget.BaseAdapter;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.ImageButton;
import android.widget.ListView;
import android.widget.Spinner;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import com.google.android.material.button.MaterialButton;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.HashSet;
import java.util.List;
import java.util.Locale;
import java.util.Set;

public class NewChatRoomActivity extends AppCompatActivity {

    private static final String ADMIN_STAR_PREFIX = "★ ";

    private TeamBoxMetaDBhelper METAdbHelper;

    private int currentUserId = -1;
    private int currentStudentId = -1;
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private String currentAvatarUrl = "";
    private int currentTwoFaEnabled = 1;

    private ImageButton btBackNewChat;
    private ImageButton btConfirmNewChatTop;
    private Spinner spNewRoomProject;
    private EditText etChatRoomName;
    private EditText etChatRoomTopic;
    private TextView tvSelectedMemberCount;
    private ListView lvSelectMembers;
    private MaterialButton btnCancelNewChat;
    private MaterialButton btnCreateChatRoom;
    private FrameLayout flNewChatOverlay;

    private final List<ProjectOption> projectOptions = new ArrayList<>();
    private final List<String> projectLabels = new ArrayList<>();
    private ArrayAdapter<String> projectAdapter;

    private final List<MemberOption> memberOptions = new ArrayList<>();
    private BaseAdapter memberAdapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_new_chat_room);

        View rootView = findViewById(R.id.flNewChatRoom);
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
        loadIncomingData(getIntent());
        resolveStudentIdIfNeeded();
        initViews();
        loadProjectsFromDb();
        loadMembersFromDb();
    }

    private void loadIncomingData(Intent intent) {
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
            currentUsername = prefs.getString(LoginActivity.KEY_USER_USERNAME, "Student");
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
        if (currentStudentId > 0 || currentUserId < 0) return;
        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        try (Cursor cursor = db.rawQuery(
                "SELECT id FROM students WHERE user_id = ? LIMIT 1",
                new String[]{String.valueOf(currentUserId)}
        )) {
            if (cursor.moveToFirst()) {
                currentStudentId = cursor.getInt(0);
            }
        } catch (Exception ignored) {
        }
    }

    private boolean isCreatorStudent(int studentId) {
        return currentStudentId > 0 && studentId == currentStudentId;
    }

    private String formatUsernameWithStar(String rawUsername, boolean isAdmin) {
        String baseName = !TextUtils.isEmpty(rawUsername) ? rawUsername.trim() : "Student";
        if (!isAdmin) {
            return baseName;
        }
        if (baseName.startsWith(ADMIN_STAR_PREFIX) || baseName.startsWith("★")) {
            return baseName;
        }
        return ADMIN_STAR_PREFIX + baseName;
    }

    private void initViews() {
        btBackNewChat = findViewById(R.id.btBackNewChat);
        btConfirmNewChatTop = findViewById(R.id.btConfirmNewChatTop);
        spNewRoomProject = findViewById(R.id.spNewRoomProject);
        etChatRoomName = findViewById(R.id.etChatRoomName);
        etChatRoomTopic = findViewById(R.id.etChatRoomTopic);
        tvSelectedMemberCount = findViewById(R.id.tvSelectedMemberCount);
        lvSelectMembers = findViewById(R.id.lvSelectMembers);
        btnCancelNewChat = findViewById(R.id.btnCancelNewChat);
        btnCreateChatRoom = findViewById(R.id.btnCreateChatRoom);
        flNewChatOverlay = findViewById(R.id.flNewChatOverlay);

        projectAdapter = new ArrayAdapter<>(
                this,
                android.R.layout.simple_spinner_item,
                projectLabels
        );
        projectAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        if (spNewRoomProject != null) {
            spNewRoomProject.setAdapter(projectAdapter);
        }

        memberAdapter = new BaseAdapter() {
            @Override
            public int getCount() {
                return memberOptions.size();
            }

            @Override
            public Object getItem(int position) {
                return memberOptions.get(position);
            }

            @Override
            public long getItemId(int position) {
                return memberOptions.get(position).studentId;
            }

            @Override
            public View getView(int position, View convertView, ViewGroup parent) {
                View row = convertView;
                if (row == null) {
                    row = LayoutInflater.from(parent.getContext())
                            .inflate(R.layout.item_selectable_member, parent, false);
                }

                MemberOption member = memberOptions.get(position);
                boolean isAdmin = isCreatorStudent(member.studentId);
                TextView tvTitle = findTitleTextView(row);
                TextView tvSubTitle = findSubtitleTextView(row);

                if (tvTitle != null) {
                    tvTitle.setText(formatUsernameWithStar(member.displayName, isAdmin));
                }
                if (tvSubTitle != null) {
                    tvSubTitle.setText(isAdmin ? member.subtitle + " · Room Admin" : member.subtitle);
                }

                if (row instanceof CheckableMemberRow && lvSelectMembers != null) {
                    boolean checked = isAdmin || lvSelectMembers.isItemChecked(position);
                    if (isAdmin && !lvSelectMembers.isItemChecked(position)) {
                        lvSelectMembers.setItemChecked(position, true);
                    }
                    ((CheckableMemberRow) row).setChecked(checked);
                }
                return row;
            }
        };

        if (lvSelectMembers != null) {
            lvSelectMembers.setChoiceMode(ListView.CHOICE_MODE_MULTIPLE);
            lvSelectMembers.setAdapter(memberAdapter);
            lvSelectMembers.setOnItemClickListener((parent, view, position, id) -> {
                if (position >= 0 && position < memberOptions.size()) {
                    MemberOption clicked = memberOptions.get(position);
                    if (isCreatorStudent(clicked.studentId)) {
                        lvSelectMembers.setItemChecked(position, true);
                        Toast.makeText(
                                this,
                                formatUsernameWithStar(currentUsername, true) + " is default Room Admin",
                                Toast.LENGTH_SHORT
                        ).show();
                    }
                }
                if (view instanceof CheckableMemberRow) {
                    ((CheckableMemberRow) view).setChecked(lvSelectMembers.isItemChecked(position));
                }
                updateSelectedCountLabel();
            });
        }

        View.OnClickListener cancelListener = v -> {
            setResult(RESULT_CANCELED);
            finish();
        };
        if (btBackNewChat != null) btBackNewChat.setOnClickListener(cancelListener);
        if (btnCancelNewChat != null) btnCancelNewChat.setOnClickListener(cancelListener);

        View.OnClickListener createListener = v -> createChatRoomInDb();
        if (btConfirmNewChatTop != null) btConfirmNewChatTop.setOnClickListener(createListener);
        if (btnCreateChatRoom != null) btnCreateChatRoom.setOnClickListener(createListener);
    }

    private TextView findTitleTextView(View row) {
        TextView v = row.findViewById(R.id.tvOptionTitle);
        if (v != null) return v;
        v = row.findViewById(R.id.tvMemberName);
        if (v != null) return v;
        return row.findViewById(R.id.lvSelectMembers);
    }

    private TextView findSubtitleTextView(View row) {
        TextView v = row.findViewById(R.id.tvOptionSubTitle);
        if (v != null) return v;
        return row.findViewById(R.id.tvMemberSubTitle);
    }

    private void loadProjectsFromDb() {
        projectOptions.clear();
        projectLabels.clear();

        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        String sql = "SELECT id, name, course_id FROM projects ORDER BY id ASC";
        try (Cursor cursor = db.rawQuery(sql, null)) {
            while (cursor.moveToNext()) {
                int id = cursor.getInt(0);
                String name = cursor.getString(1);
                Integer courseId = cursor.isNull(2) ? null : cursor.getInt(2);
                projectOptions.add(new ProjectOption(id, name, courseId));
                projectLabels.add(name);
            }
        } catch (Exception ignored) {
        }

        if (projectOptions.isEmpty()) {
            projectOptions.add(new ProjectOption(-1, "General Project", null));
            projectLabels.add("General Project");
        }

        if (projectAdapter != null) {
            projectAdapter.notifyDataSetChanged();
        }
    }

    private void loadMembersFromDb() {
        memberOptions.clear();

        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        String sql = "SELECT s.id AS student_id, " +
                "COALESCE(NULLIF(TRIM(u.username), ''), NULLIF(TRIM(s.student_number), ''), 'Student #' || s.id) AS display_name, " +
                "COALESCE(NULLIF(TRIM(s.student_number), ''), NULLIF(TRIM(u.email), ''), 'Team Member') AS subtitle " +
                "FROM students s " +
                "LEFT JOIN users u ON u.id = s.user_id " +
                "ORDER BY s.id ASC";

        try (Cursor cursor = db.rawQuery(sql, null)) {
            while (cursor.moveToNext()) {
                int studentId = cursor.getInt(0);
                String displayName = cursor.getString(1);
                String subtitle = cursor.getString(2);
                memberOptions.add(new MemberOption(studentId, displayName, subtitle));
            }
        } catch (Exception e) {
            loadMembersFromUsersFallback(db);
        }

        if (memberOptions.isEmpty()) {
            loadMembersFromUsersFallback(db);
        }

        if (memberOptions.isEmpty()) {
            memberOptions.add(new MemberOption(-1, "CHAN Ho Yin", "SE 2B · Teammate"));
            memberOptions.add(new MemberOption(-2, "CHUI Ka Chun", "SE 2B · Teammate"));
            memberOptions.add(new MemberOption(-3, "Group Member 3", "SE 2B · Teammate"));
        }

        if (lvSelectMembers != null) {
            for (int i = 0; i < memberOptions.size(); i++) {
                if (isCreatorStudent(memberOptions.get(i).studentId)) {
                    lvSelectMembers.setItemChecked(i, true);
                }
            }
        }

        if (memberAdapter != null) {
            memberAdapter.notifyDataSetChanged();
        }
        updateSelectedCountLabel();
    }

    private void loadMembersFromUsersFallback(SQLiteDatabase db) {
        String fallbackSql = "SELECT id, COALESCE(NULLIF(TRIM(username), ''), 'User #' || id) AS display_name, " +
                "COALESCE(NULLIF(TRIM(email), ''), 'Member') AS subtitle " +
                "FROM users ORDER BY id ASC";
        try (Cursor cursor = db.rawQuery(fallbackSql, null)) {
            while (cursor.moveToNext()) {
                int userId = cursor.getInt(0);
                String displayName = cursor.getString(1);
                String subtitle = cursor.getString(2);
                memberOptions.add(new MemberOption(userId, displayName, subtitle));
            }
        } catch (Exception ignored) {
        }
    }

    private void updateSelectedCountLabel() {
        if (tvSelectedMemberCount != null && lvSelectMembers != null) {
            tvSelectedMemberCount.setText(lvSelectMembers.getCheckedItemCount() + " Selected");
        }
    }

    private void createChatRoomInDb() {
        String roomName = etChatRoomName != null ? etChatRoomName.getText().toString().trim() : "";
        String topic = etChatRoomTopic != null ? etChatRoomTopic.getText().toString().trim() : "";

        if (TextUtils.isEmpty(roomName)) {
            if (etChatRoomName != null) {
                etChatRoomName.setError("Please enter a chat room name");
                etChatRoomName.requestFocus();
            }
            return;
        }

        int selectedProjIdx = spNewRoomProject != null ? spNewRoomProject.getSelectedItemPosition() : 0;
        ProjectOption selectedProject = (selectedProjIdx >= 0 && selectedProjIdx < projectOptions.size())
                ? projectOptions.get(selectedProjIdx)
                : new ProjectOption(2, "ITE4116M_SE-2B_Final Year Project", 1);

        int validProjectId = selectedProject.id > 0 ? selectedProject.id : 2;
        Integer resolvedCourseId = resolveCourseIdForProject(validProjectId, selectedProject.courseId);

        Set<Integer> selectedStudentIds = new HashSet<>();
        if (lvSelectMembers != null) {
            SparseBooleanArray checked = lvSelectMembers.getCheckedItemPositions();
            for (int i = 0; i < memberOptions.size(); i++) {
                if (checked.get(i)) {
                    int sid = memberOptions.get(i).studentId;
                    if (sid > 0) {
                        selectedStudentIds.add(sid);
                    }
                }
            }
        }
        if (currentStudentId > 0) {
            selectedStudentIds.add(currentStudentId);
        }

        if (flNewChatOverlay != null) {
            flNewChatOverlay.setVisibility(View.VISIBLE);
        }

        String starredCreatorName = formatUsernameWithStar(currentUsername, true);
        String timestamp = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());
        SQLiteDatabase db = METAdbHelper.getWritableDatabase();
        long newGroupId = -1;
        db.beginTransaction();
        try {
            // 1. 建立聊天室記錄於 "groups"
            ContentValues groupValues = new ContentValues();
            groupValues.put("project_id", validProjectId);
            if (resolvedCourseId != null) {
                groupValues.put("course_id", resolvedCourseId);
            }
            groupValues.put("name", roomName);
            groupValues.put("topic", topic);
            groupValues.put("room_type", "chat_room");
            groupValues.put("status", "Executing");
            groupValues.put("created_at", timestamp);
            if (currentStudentId > 0) {
                groupValues.put("creator_id", currentStudentId);
                groupValues.put("leader_id", currentStudentId);
            }

            newGroupId = db.insertOrThrow("\"groups\"", null, groupValues);

            // 2. 建立群組成員記錄於 "group_members"（建立者預設為 admin，其餘為 member）
            for (int studentId : selectedStudentIds) {
                boolean isAdmin = isCreatorStudent(studentId);
                ContentValues memberValues = new ContentValues();
                memberValues.put("group_id", newGroupId);
                memberValues.put("student_id", studentId);
                memberValues.put("role", isAdmin ? "admin" : "member");
                memberValues.put("joined_at", timestamp);
                db.insertWithOnConflict("group_members", null, memberValues, SQLiteDatabase.CONFLICT_IGNORE);
            }

            // 3. 建立初始系統訊息於 "group_messages"（帶星號標示 admin）
            ContentValues msgValues = new ContentValues();
            msgValues.put("group_id", newGroupId);
            if (currentUserId > 0) {
                msgValues.put("sender_user_id", currentUserId);
            }
            msgValues.put("sender_name", starredCreatorName);
            msgValues.put("message_type", "system");
            msgValues.put(
                    "message_text",
                    !TextUtils.isEmpty(topic)
                            ? "Topic: " + topic + " (Admin: " + starredCreatorName + ")"
                            : starredCreatorName + " created chat room \"" + roomName + "\" as Admin"
            );
            msgValues.put("created_at", timestamp);
            db.insert("group_messages", null, msgValues);

            // 4. 為其他被加入成員建立未讀通知於 "notifications"
            for (int studentId : selectedStudentIds) {
                if (isCreatorStudent(studentId)) continue;
                try (Cursor c = db.rawQuery(
                        "SELECT user_id FROM students WHERE id = ? LIMIT 1",
                        new String[]{String.valueOf(studentId)}
                )) {
                    if (c.moveToFirst()) {
                        int targetUserId = c.getInt(0);
                        if (targetUserId >= 0) {
                            ContentValues notif = new ContentValues();
                            notif.put("user_id", targetUserId);
                            notif.put("title", "Added to Chat Room: " + roomName);
                            notif.put(
                                    "body",
                                    !TextUtils.isEmpty(topic)
                                            ? starredCreatorName + " added you to \"" + roomName + "\" (" + topic + ")."
                                            : starredCreatorName + " added you to \"" + roomName + "\"."
                            );
                            notif.put("target_type", "group");
                            notif.put("target_id", (int) newGroupId);
                            notif.put("is_read", 0);
                            notif.put("created_at", timestamp);
                            db.insert("notifications", null, notif);
                        }
                    }
                }
            }

            db.setTransactionSuccessful();
        } catch (Exception e) {
            if (flNewChatOverlay != null) {
                flNewChatOverlay.setVisibility(View.GONE);
            }
            Toast.makeText(this, "Insert group error: " + e.getMessage(), Toast.LENGTH_LONG).show();
            return;
        } finally {
            db.endTransaction();
        }

        if (flNewChatOverlay != null) {
            flNewChatOverlay.setVisibility(View.GONE);
        }

        Intent openRoomIntent = new Intent(NewChatRoomActivity.this, ChactRoomActivity.class);
        attachSessionExtras(openRoomIntent);
        openRoomIntent.putExtra(GroupChactActivity.EXTRA_GROUP_ID, (int) newGroupId);
        openRoomIntent.putExtra(GroupChactActivity.EXTRA_GROUP_NAME, roomName);
        openRoomIntent.putExtra(GroupChactActivity.EXTRA_PROJECT_NAME, selectedProject.name);
        openRoomIntent.putExtra(GroupChactActivity.EXTRA_GROUP_STATUS, "Executing");
        startActivity(openRoomIntent);

        Intent resultIntent = new Intent();
        resultIntent.putExtra(GroupChactActivity.EXTRA_CREATED_GROUP_ID, (int) newGroupId);
        resultIntent.putExtra(GroupChactActivity.EXTRA_GROUP_NAME, roomName);
        resultIntent.putExtra(GroupChactActivity.EXTRA_PROJECT_NAME, selectedProject.name);
        setResult(RESULT_OK, resultIntent);
        finish();
    }

    private Integer resolveCourseIdForProject(int projectId, Integer fallbackCourseId) {
        if (fallbackCourseId != null) {
            return fallbackCourseId;
        }
        if (projectId <= 0) {
            return null;
        }
        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        try (Cursor cursor = db.rawQuery(
                "SELECT course_id FROM projects WHERE id = ? LIMIT 1",
                new String[]{String.valueOf(projectId)}
        )) {
            if (cursor.moveToFirst() && !cursor.isNull(0)) {
                return cursor.getInt(0);
            }
        } catch (Exception ignored) {
        }
        return null;
    }

    private void attachSessionExtras(Intent intent) {
        intent.putExtra(LoginActivity.KEY_USER_ID, currentUserId);
        intent.putExtra(LoginActivity.KEY_USER_USERNAME, currentUsername);
        intent.putExtra(LoginActivity.KEY_USER_EMAIL, currentEmail);
        intent.putExtra(LoginActivity.KEY_USER_ROLE, currentRole);
        intent.putExtra(LoginActivity.KEY_USER_AVATAR_URL, currentAvatarUrl);
        intent.putExtra(LoginActivity.KEY_TWO_FA_ENABLED, currentTwoFaEnabled);
        intent.putExtra(VerifyActivity.EXTRA_STUDENT_ID, currentStudentId);
    }

    private static class ProjectOption {
        final int id;
        final String name;
        final Integer courseId;

        ProjectOption(int id, String name, Integer courseId) {
            this.id = id;
            this.name = name;
            this.courseId = courseId;
        }
    }

    private static class MemberOption {
        final int studentId;
        final String displayName;
        final String subtitle;

        MemberOption(int studentId, String displayName, String subtitle) {
            this.studentId = studentId;
            this.displayName = displayName;
            this.subtitle = subtitle;
        }
    }
}
