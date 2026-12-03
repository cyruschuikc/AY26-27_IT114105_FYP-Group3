package com.example.teambox_alpha;

import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.os.Bundle;
import android.text.TextUtils;
import android.view.View;
import android.widget.ArrayAdapter;
import android.widget.ImageButton;
import android.widget.ListView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import com.google.android.material.floatingactionbutton.FloatingActionButton;

import java.util.ArrayList;
import java.util.List;

public class GroupChactActivity extends AppCompatActivity {

    public static final String EXTRA_GROUP_ID = "group_id";
    public static final String EXTRA_GROUP_NAME = "group_name";
    public static final String EXTRA_PROJECT_NAME = "project_name";
    public static final String EXTRA_GROUP_STATUS = "group_status";

    private TeamBoxMetaDBhelper METAdbHelper;
    private int currentUserId = -1;
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private int currentStudentId = -1;

    private ListView lvChatGroups;
    private ImageButton btnSearchChatGroups;
    private FloatingActionButton fabAddChatGroup;
    private ArrayAdapter<String> groupAdapter;
    private final List<ChatGroupItem> groupItems = new ArrayList<>();
    private final List<String> displayGroups = new ArrayList<>();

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
            loadChatGroups();
        }
    }

    private void initViews() {
        lvChatGroups = findViewById(R.id.lvChatGroups);
        btnSearchChatGroups = findViewById(R.id.btnSearchChatGroups);
        fabAddChatGroup = findViewById(R.id.fabAddChatGroup);

        if (lvChatGroups != null) {
            lvChatGroups.setItemsCanFocus(false);
            groupAdapter = new ArrayAdapter<>(
                    this,
                    android.R.layout.simple_list_item_1,
                    displayGroups
            );
            lvChatGroups.setAdapter(groupAdapter);
            lvChatGroups.setOnItemClickListener((parent, view, position, id) -> {
                if (position >= 0 && position < groupItems.size()) {
                    ChatGroupItem item = groupItems.get(position);
                    openChatRoom(item, displayGroups.get(position));
                }
            });
        }

        if (btnSearchChatGroups != null) {
            btnSearchChatGroups.setOnClickListener(v ->
                    Toast.makeText(this, "Search chat groups", Toast.LENGTH_SHORT).show()
            );
        }

        if (fabAddChatGroup != null) {
            fabAddChatGroup.setOnClickListener(v -> {
                Intent newGroupIntent = new Intent(GroupChactActivity.this, NewChatGroupActivity.class);
                newGroupIntent.putExtra(LoginActivity.KEY_USER_ID, currentUserId);
                newGroupIntent.putExtra(LoginActivity.KEY_USER_USERNAME, currentUsername);
                newGroupIntent.putExtra(VerifyActivity.EXTRA_STUDENT_ID, currentStudentId);
                try {
                    startActivity(newGroupIntent);
                } catch (Exception e) {
                    Toast.makeText(
                            GroupChactActivity.this,
                            "Cannot open NewChatGroupActivity: " + e.getMessage(),
                            Toast.LENGTH_SHORT
                    ).show();
                }
            });
        }
    }

    private void openChatRoom(ChatGroupItem item, String groupLabel) {
        Intent chatIntent = new Intent(GroupChactActivity.this, ChactRoomActivity.class);
        chatIntent.putExtra(LoginActivity.KEY_USER_ID, currentUserId);
        chatIntent.putExtra(LoginActivity.KEY_USER_USERNAME, currentUsername);
        chatIntent.putExtra(VerifyActivity.EXTRA_STUDENT_ID, currentStudentId);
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
        } catch (Exception ignored) {
            currentStudentId = -1;
        }
    }

    private void loadChatGroups() {
        groupItems.clear();
        displayGroups.clear();

        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        String sql;
        String[] args;

        if (currentStudentId >= 0) {
            sql = "SELECT g.id, g.name, COALESCE(p.name, '') AS project_name, COALESCE(g.status, '') AS status " +
                    "FROM group_members gm " +
                    "INNER JOIN \"groups\" g ON g.id = gm.group_id " +
                    "LEFT JOIN projects p ON p.id = g.project_id " +
                    "WHERE gm.student_id = ? " +
                    "ORDER BY g.id ASC";
            args = new String[]{String.valueOf(currentStudentId)};
        } else {
            sql = "SELECT g.id, g.name, COALESCE(p.name, '') AS project_name, COALESCE(g.status, '') AS status " +
                    "FROM \"groups\" g " +
                    "LEFT JOIN projects p ON p.id = g.project_id " +
                    "ORDER BY g.id ASC";
            args = null;
        }

        try (Cursor cursor = db.rawQuery(sql, args)) {
            while (cursor.moveToNext()) {
                int id = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
                String name = cursor.getString(cursor.getColumnIndexOrThrow("name"));
                String projectName = cursor.getString(cursor.getColumnIndexOrThrow("project_name"));
                String status = cursor.getString(cursor.getColumnIndexOrThrow("status"));
                groupItems.add(new ChatGroupItem(id, name, projectName, status));

                String label = name;
                if (!TextUtils.isEmpty(projectName)) {
                    label += " · " + projectName;
                }
                if (!TextUtils.isEmpty(status)) {
                    label += " (" + status + ")";
                }
                displayGroups.add(label);
            }
        } catch (Exception e) {
            Toast.makeText(this, "Load groups error: " + e.getMessage(), Toast.LENGTH_SHORT).show();
        }

        if (groupAdapter != null) {
            groupAdapter.notifyDataSetChanged();
        }
    }

    private static class ChatGroupItem {
        final int id;
        final String name;
        final String projectName;
        final String status;

        ChatGroupItem(int id, String name, String projectName, String status) {
            this.id = id;
            this.name = name;
            this.projectName = projectName;
            this.status = status;
        }
    }
}
