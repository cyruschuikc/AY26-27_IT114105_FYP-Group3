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
    private String groupName = "";
    private String groupTopic = "";
    private String projectName = "";
    private String groupStatus = "";

    private ImageButton btBackChatDetails;
    private ImageButton btEditChatRoom;
    private TextView tvChatProjectGroup;
    private TextView tvChatRoomName;
    private TextView tvChatRoomTopic;
    private SwitchMaterial swMuteChatRoom;
    private TextView tvMemberCount;
    private RecyclerView rvChatMembers;
    private TextView tvSharedFileCount;
    private RecyclerView rvSharedFiles;
    private MaterialButton btnClearChatHistory;
    private MaterialButton btnLeaveChatRoom;

    private final List<String> memberList = new ArrayList<>();
    private SimpleInfoAdapter memberAdapter;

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

        METAdbHelper = new TeamBoxMetaDBhelper(this);
        loadIncomingData(getIntent());
        initViews();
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

        if (rvChatMembers != null) {
            rvChatMembers.setLayoutManager(new LinearLayoutManager(this));
            memberAdapter = new SimpleInfoAdapter(memberList);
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

    private void showEditRoomDialog() {
        if (groupId < 0) return;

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
                    sysMsg.put("sender_name", currentUsername);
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
        if (groupId < 0) return;

        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        String roomSql = "SELECT g.project_id, g.name, COALESCE(g.topic, '') AS topic, " +
                "COALESCE(g.status, '') AS status, COALESCE(p.name, '') AS project_name " +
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
                if (!TextUtils.isEmpty(dbName)) groupName = dbName;
                groupTopic = dbTopic != null ? dbTopic : "";
                if (!TextUtils.isEmpty(dbStatus)) groupStatus = dbStatus;
                if (!TextUtils.isEmpty(dbProj)) projectName = dbProj;
            }
        } catch (Exception ignored) {
        }

        String memberSql = "SELECT COALESCE(u.username, 'Member') AS username, " +
                "COALESCE(s.student_number, '') AS student_number, " +
                "COALESCE(gm.role, '') AS role " +
                "FROM group_members gm " +
                "INNER JOIN students s ON s.id = gm.student_id " +
                "LEFT JOIN users u ON u.id = s.user_id " +
                "WHERE gm.group_id = ? ORDER BY gm.rowid ASC";

        try (Cursor cursor = db.rawQuery(memberSql, new String[]{String.valueOf(groupId)})) {
            while (cursor.moveToNext()) {
                String uname = cursor.getString(0);
                String sno = cursor.getString(1);
                String role = cursor.getString(2);

                StringBuilder sb = new StringBuilder(uname);
                if (!TextUtils.isEmpty(sno)) {
                    sb.append(" (").append(sno).append(")");
                }
                if (!TextUtils.isEmpty(role)) {
                    sb.append(" · ").append(role);
                }
                memberList.add(sb.toString());
            }
        } catch (Exception ignored) {
        }

        if (memberList.isEmpty() && !TextUtils.isEmpty(currentUsername)) {
            memberList.add(currentUsername);
        }

        if (memberAdapter != null) {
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
            topicLine.append(" · Collaborating as ").append(currentUsername);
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
