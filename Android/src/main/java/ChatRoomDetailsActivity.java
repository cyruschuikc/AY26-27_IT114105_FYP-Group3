package com.example.teambox_alpha;

import android.content.ContentValues;
import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.os.Bundle;
import android.text.TextUtils;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.EditText;
import android.widget.ImageButton;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import com.google.android.material.button.MaterialButton;
import com.google.android.material.switchmaterial.SwitchMaterial;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.List;
import java.util.Locale;

public class ChatRoomDetailsActivity extends AppCompatActivity {

    private static final String ADMIN_STAR_PREFIX = "★ ";
    private static final String ROLE_ADMIN = "admin";
    private static final String ROLE_ASSO_ADMIN = "asso. admin";
    private static final String ROLE_MEMBER = "member";
    private static final String ACTION_REMOVE_MEMBER = "Remove member from room";

    private static class RoomMemberItem {
        final int studentId;
        final String username;
        final String studentNumber;
        final String role;
        final boolean isRoomAdmin;

        RoomMemberItem(int studentId, String username, String studentNumber, String role, boolean isRoomAdmin) {
            this.studentId = studentId;
            this.username = username;
            this.studentNumber = studentNumber;
            this.role = role;
            this.isRoomAdmin = isRoomAdmin;
        }

        boolean isAssoAdmin() {
            return ROLE_ASSO_ADMIN.equalsIgnoreCase(role)
                    || "asso_admin".equalsIgnoreCase(role)
                    || "co-admin".equalsIgnoreCase(role);
        }

        boolean hasStar() {
            return isRoomAdmin || isAssoAdmin();
        }
    }

    private static class CandidateStudent {
        final int studentId;
        final String username;
        final String label;

        CandidateStudent(int studentId, String username, String label) {
            this.studentId = studentId;
            this.username = username;
            this.label = label;
        }
    }

    private TeamBoxMetaDBhelper METAdbHelper;

    private int currentUserId = -1;
    private int currentStudentId = -1;
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private String currentAvatarUrl = "";
    private int currentTwoFaEnabled = 1;
    private int groupId = -1;
    private int projectId = -1;
    private int roomAdminStudentId = -1;
    private String groupName = "";
    private String groupTopic = "";
    private String projectName = "";
    private String groupStatus = "";
    private boolean currentUserIsRoomAdmin = false;
    private boolean currentUserIsAssoAdmin = false;

    private ImageButton btBackChatDetails;
    private ImageButton btEditChatRoom;
    private TextView tvChatProjectGroup;
    private TextView tvChatRoomName;
    private TextView tvChatRoomTopic;
    private SwitchMaterial swMuteChatRoom;
    private TextView tvMemberCount;
    private MaterialButton btnAddRoomMember;
    private RecyclerView rvChatMembers;
    private TextView tvSharedFileCount;
    private RecyclerView rvSharedFiles;
    private MaterialButton btnClearChatHistory;
    private MaterialButton btnLeaveChatRoom;

    private final List<RoomMemberItem> memberList = new ArrayList<>();
    private MemberManageAdapter memberAdapter;

    private final List<String> sharedFileList = new ArrayList<>();
    private SimpleInfoAdapter sharedFileAdapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_chat_room_details);

        View rootView = findViewById(R.id.flChatRoomDetails);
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
        resolveCurrentStudentIdIfNeeded();
        initViews();
        loadRoomAndMembersFromDb();
        bindRoomDetails();
        loadSharedItems();
    }

    @Override
    protected void onResume() {
        super.onResume();
        loadRoomAndMembersFromDb();
        bindRoomDetails();
        loadSharedItems();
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

        projectId = intent.getIntExtra("project_id", -1);
        groupId = intent.getIntExtra(ChactRoomActivity.EXTRA_GROUP_ID, -1);
        if (groupId < 0) {
            groupId = intent.getIntExtra(GroupChactActivity.EXTRA_GROUP_ID, -1);
        }
        groupName = intent.getStringExtra(ChactRoomActivity.EXTRA_GROUP_NAME);
        if (TextUtils.isEmpty(groupName)) {
            groupName = intent.getStringExtra(GroupChactActivity.EXTRA_GROUP_NAME);
        }
        projectName = intent.getStringExtra(ChactRoomActivity.EXTRA_PROJECT_NAME);
        if (TextUtils.isEmpty(projectName)) {
            projectName = intent.getStringExtra(GroupChactActivity.EXTRA_PROJECT_NAME);
        }
        groupStatus = intent.getStringExtra(ChactRoomActivity.EXTRA_GROUP_STATUS);
        if (TextUtils.isEmpty(groupStatus)) {
            groupStatus = intent.getStringExtra(GroupChactActivity.EXTRA_GROUP_STATUS);
        }
    }

    private void resolveCurrentStudentIdIfNeeded() {
        if (currentStudentId > 0 || currentUserId <= 0) return;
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

    private boolean isSystemPrivilegedRole() {
        if (TextUtils.isEmpty(currentRole)) return false;
        String normalized = currentRole.trim().toLowerCase(Locale.ROOT);
        return "admin".equals(normalized)
                || "root_admin".equals(normalized)
                || "root admin".equals(normalized)
                || "teacher".equals(normalized);
    }

    private boolean canEditChatRoom() {
        return currentUserIsRoomAdmin || currentUserIsAssoAdmin || isSystemPrivilegedRole();
    }

    private void updateMemberActionPermissions() {
        if (btEditChatRoom != null) {
            boolean allowed = canEditChatRoom();
            btEditChatRoom.setVisibility(allowed ? View.VISIBLE : View.GONE);
            btEditChatRoom.setEnabled(allowed);
        }
        if (btnAddRoomMember != null) {
            btnAddRoomMember.setVisibility(currentUserIsRoomAdmin ? View.VISIBLE : View.GONE);
            btnAddRoomMember.setEnabled(currentUserIsRoomAdmin);
        }
    }

    private String formatUsernameWithStar(String rawUsername, boolean hasStar) {
        String base = !TextUtils.isEmpty(rawUsername) ? rawUsername.trim() : "Member";
        if (!hasStar) {
            return base;
        }
        if (base.startsWith(ADMIN_STAR_PREFIX) || base.startsWith("★")) {
            return base;
        }
        return ADMIN_STAR_PREFIX + base;
    }

    private void initViews() {
        btBackChatDetails = findViewById(R.id.btBackChatDetails);
        btEditChatRoom = findViewById(R.id.btEditChatRoom);
        tvChatProjectGroup = findViewById(R.id.tvChatProjectGroup);
        tvChatRoomName = findViewById(R.id.tvChatRoomName);
        tvChatRoomTopic = findViewById(R.id.tvChatRoomTopic);
        swMuteChatRoom = findViewById(R.id.swMuteChatRoom);
        tvMemberCount = findViewById(R.id.tvMemberCount);
        rvChatMembers = findViewById(R.id.rvChatMembers);
        tvSharedFileCount = findViewById(R.id.tvSharedFileCount);
        rvSharedFiles = findViewById(R.id.rvSharedFiles);
        btnClearChatHistory = findViewById(R.id.btnClearChatHistory);
        btnLeaveChatRoom = findViewById(R.id.btnLeaveChatRoom);

        btnAddRoomMember = findViewById(R.id.btnAddRoomMember);
        if (btnAddRoomMember == null && tvMemberCount != null && tvMemberCount.getParent() instanceof ViewGroup) {
            ViewGroup headerRow = (ViewGroup) tvMemberCount.getParent();
            btnAddRoomMember = new MaterialButton(
                    this,
                    null,
                    com.google.android.material.R.attr.materialButtonOutlinedStyle
            );
            btnAddRoomMember.setId(View.generateViewId());
            btnAddRoomMember.setText("+ Add");
            btnAddRoomMember.setTextSize(12f);
            btnAddRoomMember.setMinHeight(0);
            btnAddRoomMember.setMinimumHeight(0);
            int padH = (int) (10 * getResources().getDisplayMetrics().density);
            int padV = (int) (4 * getResources().getDisplayMetrics().density);
            btnAddRoomMember.setPadding(padH, padV, padH, padV);
            ViewGroup.MarginLayoutParams lp = new ViewGroup.MarginLayoutParams(
                    ViewGroup.LayoutParams.WRAP_CONTENT,
                    ViewGroup.LayoutParams.WRAP_CONTENT
            );
            lp.setMarginEnd((int) (8 * getResources().getDisplayMetrics().density));
            btnAddRoomMember.setLayoutParams(lp);
            int badgeIndex = headerRow.indexOfChild(tvMemberCount);
            headerRow.addView(btnAddRoomMember, Math.max(0, badgeIndex));
        }

        if (rvChatMembers != null) {
            rvChatMembers.setLayoutManager(new LinearLayoutManager(this));
            memberAdapter = new MemberManageAdapter(memberList, this::showMemberPermissionDialog);
            rvChatMembers.setAdapter(memberAdapter);
        }

        if (rvSharedFiles != null) {
            rvSharedFiles.setLayoutManager(new LinearLayoutManager(this));
            sharedFileAdapter = new SimpleInfoAdapter(sharedFileList);
            rvSharedFiles.setAdapter(sharedFileAdapter);
        }

        if (btBackChatDetails != null) {
            btBackChatDetails.setOnClickListener(v -> finish());
        }

        if (btEditChatRoom != null) {
            btEditChatRoom.setOnClickListener(v -> showEditRoomDialog());
        }

        if (btnAddRoomMember != null) {
            btnAddRoomMember.setOnClickListener(v -> showAddMemberDialog());
        }

        updateMemberActionPermissions();

        if (swMuteChatRoom != null) {
            SharedPreferences mutePrefs = getSharedPreferences("chat_room_mute_prefs", MODE_PRIVATE);
            String muteKey = "mute_group_" + groupId + "_user_" + currentUserId;
            swMuteChatRoom.setChecked(mutePrefs.getBoolean(muteKey, false));
            swMuteChatRoom.setOnCheckedChangeListener((buttonView, isChecked) -> {
                mutePrefs.edit().putBoolean(muteKey, isChecked).apply();
                Toast.makeText(
                        this,
                        isChecked ? "Notifications muted" : "Notifications enabled",
                        Toast.LENGTH_SHORT
                ).show();
            });
        }

        if (btnClearChatHistory != null) {
            btnClearChatHistory.setOnClickListener(v -> confirmClearChatHistory());
        }

        if (btnLeaveChatRoom != null) {
            btnLeaveChatRoom.setOnClickListener(v -> confirmLeaveChatRoom());
        }
    }

    private void showAddMemberDialog() {
        if (groupId < 0) return;
        if (!currentUserIsRoomAdmin) {
            Toast.makeText(this, "Only Room Admin can add members", Toast.LENGTH_SHORT).show();
            return;
        }

        List<CandidateStudent> candidates = queryAvailableStudents();
        if (candidates.isEmpty()) {
            Toast.makeText(this, "No available students to add", Toast.LENGTH_SHORT).show();
            return;
        }

        String[] labels = new String[candidates.size()];
        boolean[] checked = new boolean[candidates.size()];
        for (int i = 0; i < candidates.size(); i++) {
            labels[i] = candidates.get(i).label;
        }

        new AlertDialog.Builder(this)
                .setTitle("Add Members to " + (!TextUtils.isEmpty(groupName) ? groupName : "Room"))
                .setMultiChoiceItems(labels, checked, (dialog, which, isChecked) -> checked[which] = isChecked)
                .setPositiveButton("Add", (dialog, which) -> {
                    List<CandidateStudent> selected = new ArrayList<>();
                    for (int i = 0; i < candidates.size(); i++) {
                        if (checked[i]) {
                            selected.add(candidates.get(i));
                        }
                    }
                    if (selected.isEmpty()) {
                        Toast.makeText(this, "Please select at least one student", Toast.LENGTH_SHORT).show();
                        return;
                    }
                    addMembersToDb(selected);
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private List<CandidateStudent> queryAvailableStudents() {
        List<CandidateStudent> list = new ArrayList<>();
        SQLiteDatabase db = METAdbHelper.getReadableDatabase();

        int projectClassId = -1;
        boolean allowCrossClass = true;
        if (projectId > 0) {
            try (Cursor pc = db.rawQuery(
                    "SELECT class_id, COALESCE(allow_cross_class, 1) FROM projects WHERE id = ? LIMIT 1",
                    new String[]{String.valueOf(projectId)}
            )) {
                if (pc.moveToFirst()) {
                    if (!pc.isNull(0)) {
                        projectClassId = pc.getInt(0);
                    }
                    allowCrossClass = pc.getInt(1) != 0;
                }
            } catch (Exception ignored) {
            }
        }

        StringBuilder sql = new StringBuilder(
                "SELECT s.id, COALESCE(u.username, 'Student') AS username, COALESCE(s.student_number, '') AS sno " +
                        "FROM students s " +
                        "LEFT JOIN users u ON u.id = s.user_id " +
                        "WHERE s.id NOT IN (SELECT student_id FROM group_members WHERE group_id = ?) "
        );
        List<String> args = new ArrayList<>();
        args.add(String.valueOf(groupId));

        if (!allowCrossClass && projectClassId > 0) {
            sql.append("AND s.class_id = ? ");
            args.add(String.valueOf(projectClassId));
        }
        sql.append("ORDER BY u.username ASC");

        try (Cursor c = db.rawQuery(sql.toString(), args.toArray(new String[0]))) {
            while (c.moveToNext()) {
                int sid = c.getInt(0);
                String uname = c.getString(1);
                String sno = c.getString(2);
                String label = TextUtils.isEmpty(sno) ? uname : uname + " (" + sno + ")";
                list.add(new CandidateStudent(sid, uname, label));
            }
        } catch (Exception e) {
            Toast.makeText(this, "Load students error: " + e.getMessage(), Toast.LENGTH_SHORT).show();
        }
        return list;
    }

    private void addMembersToDb(List<CandidateStudent> selected) {
        if (!currentUserIsRoomAdmin || groupId < 0) return;

        SQLiteDatabase db = METAdbHelper.getWritableDatabase();
        int maxMembers = -1;
        int groupProjectId = projectId;
        int groupCourseId = -1;

        try (Cursor gc = db.rawQuery(
                "SELECT COALESCE(max_members, -1), project_id, course_id FROM \"groups\" WHERE id = ? LIMIT 1",
                new String[]{String.valueOf(groupId)}
        )) {
            if (gc.moveToFirst()) {
                maxMembers = gc.getInt(0);
                if (!gc.isNull(1)) groupProjectId = gc.getInt(1);
                if (!gc.isNull(2)) groupCourseId = gc.getInt(2);
            }
        } catch (Exception ignored) {
        }

        int currentCount = memberList.size();
        if (maxMembers > 0 && currentCount + selected.size() > maxMembers) {
            Toast.makeText(
                    this,
                    "Room limit reached (" + currentCount + "/" + maxMembers + ")",
                    Toast.LENGTH_SHORT
            ).show();
            return;
        }

        String timestamp = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());
        String actorStarred = formatUsernameWithStar(currentUsername, true);
        List<String> addedNames = new ArrayList<>();

        db.beginTransaction();
        try {
            for (CandidateStudent student : selected) {
                ContentValues values = new ContentValues();
                values.put("group_id", groupId);
                values.put("student_id", student.studentId);
                if (groupProjectId > 0) {
                    values.put("project_id", groupProjectId);
                }
                if (groupCourseId > 0) {
                    values.put("course_id", groupCourseId);
                }
                values.put("role", ROLE_MEMBER);
                values.put("role_in_group", "Member");
                long rowId = db.insertWithOnConflict("group_members", null, values, SQLiteDatabase.CONFLICT_IGNORE);
                if (rowId > 0) {
                    addedNames.add(student.username);
                }
            }

            if (!addedNames.isEmpty()) {
                ContentValues sysMsg = new ContentValues();
                sysMsg.put("group_id", groupId);
                if (currentUserId > 0) {
                    sysMsg.put("sender_user_id", currentUserId);
                }
                sysMsg.put("sender_name", actorStarred);
                sysMsg.put("message_type", "system");
                sysMsg.put("message_text", actorStarred + " added " + TextUtils.join(", ", addedNames));
                sysMsg.put("created_at", timestamp);
                db.insert("group_messages", null, sysMsg);
            }

            db.setTransactionSuccessful();
        } catch (Exception e) {
            Toast.makeText(this, "Add member failed: " + e.getMessage(), Toast.LENGTH_SHORT).show();
            return;
        } finally {
            db.endTransaction();
        }

        loadRoomAndMembersFromDb();
        bindRoomDetails();
        setResult(RESULT_OK);
        Toast.makeText(this, "Added " + addedNames.size() + " member(s)", Toast.LENGTH_SHORT).show();
    }

    private void showMemberPermissionDialog(RoomMemberItem target) {
        if (!currentUserIsRoomAdmin) {
            Toast.makeText(this, "Only Room Admin can manage members or roles", Toast.LENGTH_SHORT).show();
            return;
        }
        if (target.studentId == currentStudentId) {
            Toast.makeText(this, "Select another member to manage roles or transfer admin", Toast.LENGTH_SHORT).show();
            return;
        }

        String starredTarget = formatUsernameWithStar(target.username, true);
        List<String> actions = new ArrayList<>();
        if (target.isAssoAdmin()) {
            actions.add("Remove asso. admin (Set as member)");
        } else {
            actions.add("Grant asso. admin");
        }
        actions.add("Transfer admin role to " + target.username);
        if (!target.isRoomAdmin) {
            actions.add(ACTION_REMOVE_MEMBER);
        }

        new AlertDialog.Builder(this)
                .setTitle("Manage " + starredTarget)
                .setItems(actions.toArray(new String[0]), (dialog, which) -> {
                    String chosen = actions.get(which);
                    if (chosen.startsWith("Grant asso. admin")) {
                        updateMemberRoleInDb(target, ROLE_ASSO_ADMIN, false);
                    } else if (chosen.startsWith("Remove asso. admin")) {
                        updateMemberRoleInDb(target, ROLE_MEMBER, false);
                    } else if (ACTION_REMOVE_MEMBER.equals(chosen)) {
                        confirmRemoveMember(target);
                    } else {
                        confirmTransferAdmin(target);
                    }
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void confirmRemoveMember(RoomMemberItem target) {
        new AlertDialog.Builder(this)
                .setTitle("Remove Member")
                .setMessage("Remove " + target.username + " from this chat room?")
                .setPositiveButton("Remove", (dialog, which) -> removeMemberFromDb(target))
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void removeMemberFromDb(RoomMemberItem target) {
        if (!currentUserIsRoomAdmin || groupId < 0 || target.studentId <= 0) return;
        if (target.studentId == currentStudentId || target.isRoomAdmin) {
            Toast.makeText(this, "Cannot remove Room Admin", Toast.LENGTH_SHORT).show();
            return;
        }

        String timestamp = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());
        String actorStarred = formatUsernameWithStar(currentUsername, true);

        SQLiteDatabase db = METAdbHelper.getWritableDatabase();
        db.beginTransaction();
        try {
            int deleted = db.delete(
                    "group_members",
                    "group_id = ? AND student_id = ?",
                    new String[]{String.valueOf(groupId), String.valueOf(target.studentId)}
            );
            if (deleted > 0) {
                ContentValues sysMsg = new ContentValues();
                sysMsg.put("group_id", groupId);
                if (currentUserId > 0) {
                    sysMsg.put("sender_user_id", currentUserId);
                }
                sysMsg.put("sender_name", actorStarred);
                sysMsg.put("message_type", "system");
                sysMsg.put("message_text", actorStarred + " removed " + target.username + " from the room");
                sysMsg.put("created_at", timestamp);
                db.insert("group_messages", null, sysMsg);
            }
            db.setTransactionSuccessful();
        } catch (Exception e) {
            Toast.makeText(this, "Remove member failed: " + e.getMessage(), Toast.LENGTH_SHORT).show();
            return;
        } finally {
            db.endTransaction();
        }

        loadRoomAndMembersFromDb();
        bindRoomDetails();
        setResult(RESULT_OK);
        Toast.makeText(this, "Removed " + target.username, Toast.LENGTH_SHORT).show();
    }

    private void confirmTransferAdmin(RoomMemberItem target) {
        new AlertDialog.Builder(this)
                .setTitle("Transfer Admin Role")
                .setMessage("Transfer Room Admin to " + target.username + "? You will become a normal member.")
                .setPositiveButton("Transfer", (dialog, which) -> updateMemberRoleInDb(target, ROLE_ADMIN, true))
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void updateMemberRoleInDb(RoomMemberItem target, String newRoleForTarget, boolean transferAdmin) {
        if (groupId < 0 || target.studentId <= 0) return;

        String timestamp = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());
        String actorStarred = formatUsernameWithStar(currentUsername, true);
        String targetStarred = formatUsernameWithStar(target.username, true);

        SQLiteDatabase db = METAdbHelper.getWritableDatabase();
        db.beginTransaction();
        try {
            ContentValues targetValues = new ContentValues();
            targetValues.put("role", newRoleForTarget);
            db.update(
                    "group_members",
                    targetValues,
                    "group_id = ? AND student_id = ?",
                    new String[]{String.valueOf(groupId), String.valueOf(target.studentId)}
            );

            if (transferAdmin) {
                ContentValues selfValues = new ContentValues();
                selfValues.put("role", ROLE_MEMBER);
                db.update(
                        "group_members",
                        selfValues,
                        "group_id = ? AND student_id = ?",
                        new String[]{String.valueOf(groupId), String.valueOf(currentStudentId)}
                );

                ContentValues groupValues = new ContentValues();
                groupValues.put("leader_id", target.studentId);
                db.update("\"groups\"", groupValues, "id = ?", new String[]{String.valueOf(groupId)});
            }

            String logText;
            if (transferAdmin) {
                logText = actorStarred + " transferred Room Admin to " + targetStarred;
            } else if (ROLE_ASSO_ADMIN.equals(newRoleForTarget)) {
                logText = actorStarred + " granted asso. admin to " + targetStarred;
            } else {
                logText = actorStarred + " removed asso. admin from " + target.username;
            }

            ContentValues sysMsg = new ContentValues();
            sysMsg.put("group_id", groupId);
            if (currentUserId > 0) {
                sysMsg.put("sender_user_id", currentUserId);
            }
            sysMsg.put("sender_name", actorStarred);
            sysMsg.put("message_type", "system");
            sysMsg.put("message_text", logText);
            sysMsg.put("created_at", timestamp);
            db.insert("group_messages", null, sysMsg);

            db.setTransactionSuccessful();
        } catch (Exception e) {
            Toast.makeText(this, "Role update error: " + e.getMessage(), Toast.LENGTH_SHORT).show();
            return;
        } finally {
            db.endTransaction();
        }

        loadRoomAndMembersFromDb();
        bindRoomDetails();
        setResult(RESULT_OK);
        Toast.makeText(this, "Updated role for " + target.username, Toast.LENGTH_SHORT).show();
    }

    private void showEditRoomDialog() {
        if (groupId < 0) return;
        if (!canEditChatRoom()) {
            Toast.makeText(
                    this,
                    "Only Room Admin or Asso. Admin can edit chat room details",
                    Toast.LENGTH_SHORT
            ).show();
            return;
        }

        LinearLayout container = new LinearLayout(this);
        container.setOrientation(LinearLayout.VERTICAL);
        int pad = (int) (16 * getResources().getDisplayMetrics().density);
        container.setPadding(pad, pad, pad, 0);

        final EditText etName = new EditText(this);
        etName.setHint("Room name");
        etName.setText(groupName);
        container.addView(etName);

        final EditText etTopic = new EditText(this);
        etTopic.setHint("Room topic (optional)");
        etTopic.setText(groupTopic);
        container.addView(etTopic);

        new AlertDialog.Builder(this)
                .setTitle("Edit Room Details")
                .setView(container)
                .setPositiveButton("Save", (dialog, which) -> {
                    String newName = etName.getText().toString().trim();
                    String newTopic = etTopic.getText().toString().trim();
                    if (TextUtils.isEmpty(newName)) {
                        Toast.makeText(this, "Room name cannot be empty", Toast.LENGTH_SHORT).show();
                        return;
                    }

                    SQLiteDatabase db = METAdbHelper.getWritableDatabase();
                    ContentValues values = new ContentValues();
                    values.put("name", newName);
                    values.put("topic", newTopic);
                    db.update("\"groups\"", values, "id = ?", new String[]{String.valueOf(groupId)});

                    String timestamp = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());
                    ContentValues sysMsg = new ContentValues();
                    sysMsg.put("group_id", groupId);
                    if (currentUserId > 0) {
                        sysMsg.put("sender_user_id", currentUserId);
                    }
                    boolean actorHasStar = currentUserIsRoomAdmin || currentUserIsAssoAdmin;
                    sysMsg.put("sender_name", formatUsernameWithStar(currentUsername, actorHasStar));
                    sysMsg.put("message_type", "system");
                    sysMsg.put(
                            "message_text",
                            !TextUtils.isEmpty(newTopic)
                                    ? "Updated room to \"" + newName + "\" · Topic: " + newTopic
                                    : "Updated room name to \"" + newName + "\""
                    );
                    sysMsg.put("created_at", timestamp);
                    db.insert("group_messages", null, sysMsg);

                    groupName = newName;
                    groupTopic = newTopic;
                    bindRoomDetails();
                    setResult(RESULT_OK);
                    Toast.makeText(this, "Room details updated", Toast.LENGTH_SHORT).show();
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void loadRoomAndMembersFromDb() {
        memberList.clear();
        roomAdminStudentId = -1;
        currentUserIsRoomAdmin = false;
        currentUserIsAssoAdmin = false;
        if (groupId < 0) {
            updateMemberActionPermissions();
            return;
        }

        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        String roomSql = "SELECT g.project_id, g.name, COALESCE(g.topic, '') AS topic, " +
                "COALESCE(g.status, '') AS status, COALESCE(p.name, '') AS project_name, " +
                "COALESCE(g.leader_id, COALESCE(g.creator_id, -1)) AS room_admin_sid " +
                "FROM \"groups\" g " +
                "LEFT JOIN projects p ON p.id = g.project_id " +
                "WHERE g.id = ? LIMIT 1";

        try (Cursor cursor = db.rawQuery(roomSql, new String[]{String.valueOf(groupId)})) {
            if (cursor.moveToFirst()) {
                if (!cursor.isNull(0)) {
                    projectId = cursor.getInt(0);
                }
                String dbName = cursor.getString(1);
                String dbTopic = cursor.getString(2);
                String dbStatus = cursor.getString(3);
                String dbProj = cursor.getString(4);
                roomAdminStudentId = cursor.getInt(5);

                if (!TextUtils.isEmpty(dbName)) groupName = dbName;
                groupTopic = dbTopic != null ? dbTopic : "";
                if (!TextUtils.isEmpty(dbStatus)) groupStatus = dbStatus;
                if (!TextUtils.isEmpty(dbProj)) projectName = dbProj;
            }
        } catch (Exception ignored) {
        }

        String memberSql = "SELECT gm.student_id, COALESCE(u.username, 'Member') AS username, " +
                "COALESCE(s.student_number, '') AS student_number, " +
                "COALESCE(gm.role, 'member') AS role " +
                "FROM group_members gm " +
                "INNER JOIN students s ON s.id = gm.student_id " +
                "LEFT JOIN users u ON u.id = s.user_id " +
                "WHERE gm.group_id = ? ORDER BY gm.rowid ASC";

        try (Cursor cursor = db.rawQuery(memberSql, new String[]{String.valueOf(groupId)})) {
            while (cursor.moveToNext()) {
                int sid = cursor.getInt(0);
                String uname = cursor.getString(1);
                String sno = cursor.getString(2);
                String role = cursor.getString(3);

                boolean isRoomAdmin = (roomAdminStudentId > 0 && sid == roomAdminStudentId)
                        || ROLE_ADMIN.equalsIgnoreCase(role)
                        || "leader".equalsIgnoreCase(role);
                String effectiveRole = isRoomAdmin ? ROLE_ADMIN : role;

                RoomMemberItem item = new RoomMemberItem(sid, uname, sno, effectiveRole, isRoomAdmin);
                if (sid == currentStudentId) {
                    if (isRoomAdmin) {
                        currentUserIsRoomAdmin = true;
                    }
                    if (item.isAssoAdmin()) {
                        currentUserIsAssoAdmin = true;
                    }
                }
                memberList.add(item);
            }
        } catch (Exception ignored) {
        }

        if (memberList.isEmpty() && !TextUtils.isEmpty(currentUsername)) {
            memberList.add(new RoomMemberItem(currentStudentId, currentUsername, "", ROLE_MEMBER, false));
        }

        updateMemberActionPermissions();

        if (memberAdapter != null) {
            memberAdapter.setCanManageRoles(currentUserIsRoomAdmin, currentStudentId);
            memberAdapter.notifyDataSetChanged();
        }
    }

    private void bindRoomDetails() {
        String displayProj = !TextUtils.isEmpty(projectName) ? projectName : "Project";
        String displayGroup = !TextUtils.isEmpty(groupName) ? groupName : "Chat Room #" + groupId;
        String displayStatus = !TextUtils.isEmpty(groupStatus) ? groupStatus : "Active";

        if (tvChatProjectGroup != null) {
            tvChatProjectGroup.setText(displayProj + " · Group #" + (groupId >= 0 ? groupId : "-"));
        }
        if (tvChatRoomName != null) {
            tvChatRoomName.setText(displayGroup);
        }
        if (tvChatRoomTopic != null) {
            StringBuilder topicLine = new StringBuilder("Status: ").append(displayStatus);
            if (!TextUtils.isEmpty(groupTopic)) {
                topicLine.append(" · Topic: ").append(groupTopic);
            }
            boolean actorHasStar = currentUserIsRoomAdmin || currentUserIsAssoAdmin;
            topicLine.append(" · Collaborating as ")
                    .append(formatUsernameWithStar(currentUsername, actorHasStar));
            tvChatRoomTopic.setText(topicLine.toString());
        }
        if (tvMemberCount != null) {
            tvMemberCount.setText(memberList.size() + " Members");
        }
    }

    private void loadSharedItems() {
        sharedFileList.clear();
        SQLiteDatabase db = METAdbHelper.getReadableDatabase();

        if (projectId >= 0) {
            String fileSql = "SELECT file_name, COALESCE(file_type, '') AS file_type, COALESCE(review_status, '') AS review_status " +
                    "FROM project_files WHERE project_id = ? ORDER BY id DESC";
            try (Cursor cursor = db.rawQuery(fileSql, new String[]{String.valueOf(projectId)})) {
                while (cursor.moveToNext()) {
                    String fileName = cursor.getString(0);
                    String fileType = cursor.getString(1);
                    String reviewStatus = cursor.getString(2);
                    StringBuilder line = new StringBuilder("[File] ").append(fileName);
                    if (!TextUtils.isEmpty(fileType)) {
                        line.append(" (").append(fileType).append(")");
                    }
                    if (!TextUtils.isEmpty(reviewStatus)) {
                        line.append(" · ").append(reviewStatus);
                    }
                    sharedFileList.add(line.toString());
                }
            } catch (Exception ignored) {
            }
        }

        if (groupId >= 0) {
            String msgSql = "SELECT sender_name, message_text, COALESCE(created_at, '') AS created_at " +
                    "FROM group_messages WHERE group_id = ? " +
                    "AND (message_type = 'file' OR message_text LIKE '%http%' OR message_text LIKE '%file:%' OR message_text LIKE '%[File]%') " +
                    "ORDER BY id DESC";
            try (Cursor cursor = db.rawQuery(msgSql, new String[]{String.valueOf(groupId)})) {
                while (cursor.moveToNext()) {
                    String sender = cursor.getString(0);
                    String content = cursor.getString(1);
                    String time = cursor.getString(2);
                    String line = sender + ": " + content;
                    if (!TextUtils.isEmpty(time)) {
                        line += " (" + time + ")";
                    }
                    sharedFileList.add(line);
                }
            } catch (Exception ignored) {
            }
        }

        if (sharedFileList.isEmpty()) {
            sharedFileList.add("No shared files or links yet");
        }

        if (tvSharedFileCount != null) {
            int count = "No shared files or links yet".equals(sharedFileList.get(0))
                    ? 0
                    : sharedFileList.size();
            tvSharedFileCount.setText(count + " items");
        }
        if (sharedFileAdapter != null) {
            sharedFileAdapter.notifyDataSetChanged();
        }
    }

    private void confirmClearChatHistory() {
        if (groupId < 0) return;
        String targetGroup = !TextUtils.isEmpty(groupName) ? groupName : "this group";
        new AlertDialog.Builder(this)
                .setTitle("Clear Chat History")
                .setMessage("Delete all messages in " + targetGroup + "?")
                .setPositiveButton("Clear", (dialog, which) -> {
                    SQLiteDatabase db = METAdbHelper.getWritableDatabase();
                    db.delete("group_messages", "group_id = ?", new String[]{String.valueOf(groupId)});
                    Intent resultIntent = new Intent();
                    resultIntent.putExtra(ChactRoomActivity.EXTRA_CHAT_CLEARED, true);
                    setResult(RESULT_OK, resultIntent);
                    finish();
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void confirmLeaveChatRoom() {
        if (groupId < 0) return;
        if (currentUserIsRoomAdmin) {
            Toast.makeText(this, "Transfer Room Admin to another member before leaving", Toast.LENGTH_SHORT).show();
            return;
        }
        String targetGroup = !TextUtils.isEmpty(groupName) ? groupName : "this group";
        new AlertDialog.Builder(this)
                .setTitle("Leave Chat Room")
                .setMessage("Leave " + targetGroup + "?")
                .setPositiveButton("Leave", (dialog, which) -> {
                    if (currentStudentId > 0) {
                        SQLiteDatabase db = METAdbHelper.getWritableDatabase();
                        db.delete(
                                "group_members",
                                "group_id = ? AND student_id = ?",
                                new String[]{String.valueOf(groupId), String.valueOf(currentStudentId)}
                        );
                    }
                    Toast.makeText(this, "Left " + targetGroup, Toast.LENGTH_SHORT).show();
                    Intent listIntent = new Intent(ChatRoomDetailsActivity.this, GroupChactActivity.class);
                    listIntent.putExtra(LoginActivity.KEY_USER_ID, currentUserId);
                    listIntent.putExtra(LoginActivity.KEY_USER_USERNAME, currentUsername);
                    listIntent.putExtra(LoginActivity.KEY_USER_EMAIL, currentEmail);
                    listIntent.putExtra(LoginActivity.KEY_USER_ROLE, currentRole);
                    listIntent.putExtra(LoginActivity.KEY_USER_AVATAR_URL, currentAvatarUrl);
                    listIntent.putExtra(LoginActivity.KEY_TWO_FA_ENABLED, currentTwoFaEnabled);
                    listIntent.putExtra(VerifyActivity.EXTRA_STUDENT_ID, currentStudentId);
                    listIntent.addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP);
                    setResult(RESULT_OK);
                    startActivity(listIntent);
                    finish();
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private interface OnMemberClickListener {
        void onMemberClick(RoomMemberItem item);
    }

    private class MemberManageAdapter extends RecyclerView.Adapter<MemberManageAdapter.MemberViewHolder> {

        private final List<RoomMemberItem> items;
        private final OnMemberClickListener listener;
        private boolean canManageRoles = false;
        private int selfStudentId = -1;

        MemberManageAdapter(List<RoomMemberItem> items, OnMemberClickListener listener) {
            this.items = items;
            this.listener = listener;
        }

        void setCanManageRoles(boolean canManageRoles, int selfStudentId) {
            this.canManageRoles = canManageRoles;
            this.selfStudentId = selfStudentId;
        }

        @NonNull
        @Override
        public MemberViewHolder onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            View view = LayoutInflater.from(parent.getContext())
                    .inflate(R.layout.item_chat_room_member, parent, false);
            return new MemberViewHolder(view);
        }

        @Override
        public void onBindViewHolder(@NonNull MemberViewHolder holder, int position) {
            RoomMemberItem item = items.get(position);
            holder.tvMemberDisplayName.setText(formatUsernameWithStar(item.username, item.hasStar()));

            StringBuilder meta = new StringBuilder();
            if (!TextUtils.isEmpty(item.studentNumber)) {
                meta.append(item.studentNumber).append(" · ");
            }
            meta.append(item.role);
            holder.tvMemberRoleMeta.setText(meta.toString());

            boolean manageable = canManageRoles && item.studentId != selfStudentId && item.studentId > 0;
            holder.tvMemberActionHint.setVisibility(manageable ? View.VISIBLE : View.GONE);
            holder.tvMemberActionHint.setText("Manage");
            holder.itemView.setOnClickListener(v -> {
                if (listener != null) {
                    listener.onMemberClick(item);
                }
            });
        }

        @Override
        public int getItemCount() {
            return items.size();
        }

        class MemberViewHolder extends RecyclerView.ViewHolder {
            final TextView tvMemberDisplayName;
            final TextView tvMemberRoleMeta;
            final TextView tvMemberActionHint;

            MemberViewHolder(@NonNull View itemView) {
                super(itemView);
                tvMemberDisplayName = itemView.findViewById(R.id.tvMemberDisplayName);
                tvMemberRoleMeta = itemView.findViewById(R.id.tvMemberRoleMeta);
                tvMemberActionHint = itemView.findViewById(R.id.tvMemberActionHint);
            }
        }
    }

    private static class SimpleInfoAdapter extends RecyclerView.Adapter<SimpleInfoAdapter.InfoViewHolder> {

        private final List<String> items;

        SimpleInfoAdapter(List<String> items) {
            this.items = items;
        }

        @NonNull
        @Override
        public InfoViewHolder onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            View view = LayoutInflater.from(parent.getContext())
                    .inflate(android.R.layout.simple_list_item_1, parent, false);
            return new InfoViewHolder(view);
        }

        @Override
        public void onBindViewHolder(@NonNull InfoViewHolder holder, int position) {
            holder.textView.setText(items.get(position));
        }

        @Override
        public int getItemCount() {
            return items.size();
        }

        static class InfoViewHolder extends RecyclerView.ViewHolder {
            final TextView textView;

            InfoViewHolder(@NonNull View itemView) {
                super(itemView);
                textView = itemView.findViewById(android.R.id.text1);
            }
        }
    }
}
