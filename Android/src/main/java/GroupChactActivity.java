package com.example.teambox_alpha;

import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.graphics.Color;
import android.graphics.drawable.GradientDrawable;
import android.os.Bundle;
import android.text.TextUtils;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.BaseAdapter;
import android.widget.EditText;
import android.widget.ImageButton;
import android.widget.ListView;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.activity.result.ActivityResultLauncher;
import androidx.activity.result.contract.ActivityResultContracts;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import com.google.android.material.floatingactionbutton.FloatingActionButton;

import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

public class GroupChactActivity extends AppCompatActivity {

    public static final String EXTRA_GROUP_ID = "group_id";
    public static final String EXTRA_GROUP_NAME = "group_name";
    public static final String EXTRA_PROJECT_NAME = "project_name";
    public static final String EXTRA_GROUP_STATUS = "group_status";
    public static final String EXTRA_CREATED_GROUP_ID = "created_group_id";

    private TeamBoxMetaDBhelper METAdbHelper;
    private int currentUserId = -1;
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private String currentAvatarUrl = "";
    private int currentTwoFaEnabled = 1;
    private int currentStudentId = -1;
    private int lastCreatedGroupId = -1;
    private String searchKeyword = "";

    private ListView lvChatGroups;
    private ImageButton btnSearchChatGroups;
    private FloatingActionButton fabAddChatGroup;
    private ChatGroupAdapter groupAdapter;
    private final List<ChatGroupItem> allGroupItems = new ArrayList<>();
    private final List<ChatGroupItem> groupItems = new ArrayList<>();

    private final ActivityResultLauncher<Intent> newChatRoomLauncher =
            registerForActivityResult(new ActivityResultContracts.StartActivityForResult(), result -> {
                if (result.getResultCode() == RESULT_OK) {
                    Intent data = result.getData();
                    if (data != null) {
                        lastCreatedGroupId = data.getIntExtra(EXTRA_CREATED_GROUP_ID, -1);
                    }
                    resolveStudentIdByUserId(currentUserId);
                    loadChatGroups();
                    Toast.makeText(this, "Chat room created", Toast.LENGTH_SHORT).show();
                }
            });

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_group_chact);

        View rootView = findViewById(android.R.id.content);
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
        refreshSessionAndGroups(getIntent());
    }

    @Override
    protected void onNewIntent(@NonNull Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        refreshSessionAndGroups(intent);
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (METAdbHelper != null) {
            resolveStudentIdByUserId(currentUserId);
            loadChatGroups();
        }
    }

    private void initViews() {
        lvChatGroups = findViewById(R.id.lvChatGroups);
        btnSearchChatGroups = findViewById(R.id.btnSearchChatGroups);
        fabAddChatGroup = findViewById(R.id.fabAddChatGroup);

        if (lvChatGroups != null) {
            lvChatGroups.setItemsCanFocus(false);
            groupAdapter = new ChatGroupAdapter();
            lvChatGroups.setAdapter(groupAdapter);
            lvChatGroups.setOnItemClickListener((parent, view, position, id) -> {
                if (position >= 0 && position < groupItems.size()) {
                    ChatGroupItem item = groupItems.get(position);
                    openChatRoom(item, buildGroupLabel(item));
                }
            });
        }

        if (btnSearchChatGroups != null) {
            btnSearchChatGroups.setOnClickListener(v -> showSearchDialog());
        }

        if (fabAddChatGroup != null) {
            fabAddChatGroup.setOnClickListener(v -> {
                Intent newRoomIntent = new Intent(GroupChactActivity.this, NewChatRoomActivity.class);
                attachSessionExtras(newRoomIntent);
                try {
                    newChatRoomLauncher.launch(newRoomIntent);
                } catch (Exception e) {
                    Toast.makeText(
                            GroupChactActivity.this,
                            "Cannot open NewChatRoomActivity: " + e.getMessage(),
                            Toast.LENGTH_SHORT
                    ).show();
                }
            });
        }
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

    private void showSearchDialog() {
        EditText input = new EditText(this);
        input.setHint("Filter by group, project, or message...");
        input.setText(searchKeyword);
        input.setSelection(input.getText().length());

        new AlertDialog.Builder(this)
                .setTitle("Search Chat Groups")
                .setView(input)
                .setPositiveButton("Search", (dialog, which) -> {
                    searchKeyword = input.getText().toString().trim();
                    applySearchFilter();
                })
                .setNeutralButton("Clear", (dialog, which) -> {
                    searchKeyword = "";
                    applySearchFilter();
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void openChatRoom(ChatGroupItem item, String groupLabel) {
        Intent chatIntent = new Intent(GroupChactActivity.this, ChactRoomActivity.class);
        attachSessionExtras(chatIntent);
        chatIntent.putExtra(EXTRA_GROUP_ID, item.id);
        chatIntent.putExtra(EXTRA_GROUP_NAME, item.name);
        chatIntent.putExtra(EXTRA_PROJECT_NAME, item.projectName);
        chatIntent.putExtra(EXTRA_GROUP_STATUS, item.status);
        chatIntent.putExtra("group_label", groupLabel);

        try {
            startActivity(chatIntent);
        } catch (Exception e) {
            Toast.makeText(
                    GroupChactActivity.this,
                    "Cannot open ChactRoomActivity: " + e.getMessage(),
                    Toast.LENGTH_LONG
            ).show();
        }
    }

    private void refreshSessionAndGroups(Intent intent) {
        loadSessionData(intent);
        resolveStudentIdByUserId(currentUserId);
        loadChatGroups();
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
    }

    private void resolveStudentIdByUserId(int userId) {
        if (userId <= 0) {
            return;
        }
        SQLiteDatabase METAdb = METAdbHelper.getReadableDatabase();
        String sql = "SELECT id FROM students WHERE user_id = ? LIMIT 1";
        try (Cursor cursor = METAdb.rawQuery(sql, new String[]{String.valueOf(userId)})) {
            if (cursor.moveToFirst()) {
                currentStudentId = cursor.getInt(0);
            }
        } catch (Exception ignored) {
        }
    }

    private void loadChatGroups() {
        allGroupItems.clear();

        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        String baseSelect = "SELECT g.id, g.name, COALESCE(p.name, '') AS project_name, COALESCE(g.status, '') AS status, " +
                "(SELECT COUNT(*) FROM group_messages gm_msg WHERE gm_msg.group_id = g.id) AS msg_count, " +
                "(SELECT COALESCE(m.sender_name || ': ' || m.message_text, '') " +
                " FROM group_messages m WHERE m.group_id = g.id ORDER BY m.id DESC LIMIT 1) AS last_msg ";

        String allSql = baseSelect +
                "FROM \"groups\" g " +
                "LEFT JOIN projects p ON p.id = g.project_id " +
                "GROUP BY g.id " +
                "ORDER BY g.id DESC";
        readGroupsQuery(db, allSql, null);

        applySearchFilter();
    }

    private void readGroupsQuery(SQLiteDatabase db, String sql, String[] args) {
        try (Cursor cursor = db.rawQuery(sql, args)) {
            while (cursor.moveToNext()) {
                int id = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
                String name = cursor.getString(cursor.getColumnIndexOrThrow("name"));
                String projectName = cursor.getString(cursor.getColumnIndexOrThrow("project_name"));
                String status = cursor.getString(cursor.getColumnIndexOrThrow("status"));
                int msgCount = cursor.getInt(cursor.getColumnIndexOrThrow("msg_count"));
                String lastMsg = cursor.getString(cursor.getColumnIndexOrThrow("last_msg"));
                allGroupItems.add(new ChatGroupItem(id, name, projectName, status, msgCount, lastMsg));
            }
        } catch (Exception e) {
            Toast.makeText(this, "Load groups error: " + e.getMessage(), Toast.LENGTH_SHORT).show();
        }
    }

    private void applySearchFilter() {
        groupItems.clear();

        String query = searchKeyword.toLowerCase(Locale.getDefault());
        for (ChatGroupItem item : allGroupItems) {
            boolean matches = TextUtils.isEmpty(query)
                    || (item.name != null && item.name.toLowerCase(Locale.getDefault()).contains(query))
                    || (item.projectName != null && item.projectName.toLowerCase(Locale.getDefault()).contains(query))
                    || (item.lastMsg != null && item.lastMsg.toLowerCase(Locale.getDefault()).contains(query));
            if (matches) {
                groupItems.add(item);
            }
        }

        if (groupAdapter != null) {
            groupAdapter.notifyDataSetChanged();
        }
    }

    private String buildGroupLabel(ChatGroupItem item) {
        StringBuilder label = new StringBuilder(item.name != null ? item.name : "");
        if (!TextUtils.isEmpty(item.projectName)) {
            label.append(" · ").append(item.projectName);
        }
        if (!TextUtils.isEmpty(item.status)) {
            label.append(" (").append(item.status).append(")");
        }
        if (item.msgCount > 0) {
            label.append(" · ").append(item.msgCount)
                    .append(item.msgCount == 1 ? " msg" : " msgs");
        }
        if (!TextUtils.isEmpty(item.lastMsg)) {
            label.append("\n").append(item.lastMsg);
        }
        return label.toString();
    }

    private static class ChatGroupItem {
        final int id;
        final String name;
        final String projectName;
        final String status;
        final int msgCount;
        final String lastMsg;

        ChatGroupItem(int id, String name, String projectName, String status, int msgCount, String lastMsg) {
            this.id = id;
            this.name = name;
            this.projectName = projectName;
            this.status = status;
            this.msgCount = msgCount;
            this.lastMsg = lastMsg;
        }
    }

    private class ChatGroupAdapter extends BaseAdapter {

        @Override
        public int getCount() {
            return groupItems.size();
        }

        @Override
        public ChatGroupItem getItem(int position) {
            return groupItems.get(position);
        }

        @Override
        public long getItemId(int position) {
            return groupItems.get(position).id;
        }

        @Override
        public View getView(int position, View convertView, ViewGroup parent) {
            View row = convertView;
            if (row == null) {
                row = LayoutInflater.from(parent.getContext())
                        .inflate(R.layout.item_chat_group_row, parent, false);
            }

            ChatGroupItem item = getItem(position);

            TextView tvBadge = row.findViewById(R.id.tvGroupAvatarBadge);
            TextView tvTitle = row.findViewById(R.id.tvGroupRowTitle);
            TextView tvSubtitle = row.findViewById(R.id.tvGroupRowSubtitle);
            TextView tvMsgBadge = row.findViewById(R.id.tvGroupMsgBadge);

            if (tvBadge != null) {
                String letter = "G";
                if (!TextUtils.isEmpty(item.name)) {
                    letter = item.name.trim().substring(0, 1).toUpperCase(Locale.ROOT);
                }
                tvBadge.setText(letter);

                GradientDrawable badgeBg = new GradientDrawable();
                badgeBg.setShape(GradientDrawable.RECTANGLE);
                badgeBg.setCornerRadius(16f);
                badgeBg.setColor(Color.parseColor("#E3F2FD"));
                tvBadge.setBackground(badgeBg);
                tvBadge.setTextColor(Color.parseColor("#004C99"));
            }

            if (tvTitle != null) {
                tvTitle.setText(!TextUtils.isEmpty(item.name) ? item.name : "Unnamed Group");
            }

            if (tvSubtitle != null) {
                StringBuilder sub = new StringBuilder();
                if (!TextUtils.isEmpty(item.projectName)) {
                    sub.append(item.projectName);
                }
                if (!TextUtils.isEmpty(item.status)) {
                    if (sub.length() > 0) sub.append(" · ");
                    sub.append(item.status);
                }
                if (!TextUtils.isEmpty(item.lastMsg)) {
                    if (sub.length() > 0) sub.append("\n");
                    sub.append(item.lastMsg);
                }
                if (sub.length() == 0) {
                    sub.append("No messages yet");
                }
                tvSubtitle.setText(sub.toString());
            }

            if (tvMsgBadge != null) {
                tvMsgBadge.setText(item.msgCount + (item.msgCount == 1 ? " msg" : " msgs"));
            }

            return row;
        }
    }
}
