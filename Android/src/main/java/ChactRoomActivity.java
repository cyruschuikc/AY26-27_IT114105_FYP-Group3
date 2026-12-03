package com.example.teambox_alpha;

import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.os.Bundle;
import android.text.TextUtils;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.view.inputmethod.EditorInfo;
import android.widget.EditText;
import android.widget.ImageButton;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.List;
import java.util.Locale;

public class ChactRoomActivity extends AppCompatActivity {

    private TeamBoxMetaDBhelper METAdbHelper;

    private int currentUserId = -1;
    private String currentUsername = "";
    private int currentStudentId = -1;
    private int groupId = -1;
    private String groupName = "";
    private String projectName = "";
    private String groupStatus = "";
    private int memberCount = 0;

    private ImageButton btBack4;
    private TextView tvRoomTitle;
    private TextView tvRoomSubtitle;
    private ImageButton btRmInfo;
    private RecyclerView rvMessages;
    private ImageButton btAttachFile;
    private EditText etMsg;
    private ImageButton btSendMsg;

    private final List<String> messages = new ArrayList<>();
    private MessageAdapter messageAdapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_chact_room);

        View rootView = findViewById(android.R.id.content);
        if (rootView != null) {
            ViewCompat.setOnApplyWindowInsetsListener(rootView, (v, insets) -> {
                Insets systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
                v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom);
                return insets;
            });
        }

        METAdbHelper = new TeamBoxMetaDBhelper(this);
        ensureChatMessagesTable();
        loadIncomingData(getIntent());
        initViews();
        loadGroupRoomInfo();
        bindRoomHeader();
        loadMessagesFromDb();
    }

    private void ensureChatMessagesTable() {
        SQLiteDatabase db = METAdbHelper.getWritableDatabase();
        db.execSQL("CREATE TABLE IF NOT EXISTS chat_messages (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "group_id INTEGER NOT NULL," +
                "sender_user_id INTEGER," +
                "sender_name TEXT NOT NULL," +
                "content TEXT NOT NULL," +
                "created_at TEXT DEFAULT CURRENT_TIMESTAMP," +
                "FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE" +
                ")");
        db.execSQL("CREATE INDEX IF NOT EXISTS idx_chat_messages_group " +
                "ON chat_messages(group_id, id)");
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
        currentUsername = intent.getStringExtra(LoginActivity.KEY_USER_USERNAME);
        if (TextUtils.isEmpty(currentUsername)) {
            currentUsername = prefs.getString(LoginActivity.KEY_USER_USERNAME, "Student");
        }

        groupId = intent.getIntExtra(GroupChactActivity.EXTRA_GROUP_ID, -1);
        groupName = intent.getStringExtra(GroupChactActivity.EXTRA_GROUP_NAME);
        projectName = intent.getStringExtra(GroupChactActivity.EXTRA_PROJECT_NAME);
        groupStatus = intent.getStringExtra(GroupChactActivity.EXTRA_GROUP_STATUS);
    }

    private void initViews() {
        btBack4 = findViewById(R.id.btBack4);
        tvRoomTitle = findViewById(R.id.tvRoomTitle);
        tvRoomSubtitle = findViewById(R.id.tvRoomSubtitle);
        btRmInfo = findViewById(R.id.btRmInfo);
        rvMessages = findViewById(R.id.rvMessages);
        btAttachFile = findViewById(R.id.btAttachFile);
        etMsg = findViewById(R.id.etMsg);
        btSendMsg = findViewById(R.id.btSendMsg);

        if (rvMessages != null) {
            rvMessages.setLayoutManager(new LinearLayoutManager(this));
            messageAdapter = new MessageAdapter(messages);
            rvMessages.setAdapter(messageAdapter);
        }

        if (btBack4 != null) {
            btBack4.setOnClickListener(v -> finish());
        }

        if (btRmInfo != null) {
            btRmInfo.setOnClickListener(v -> Toast.makeText(
                    this,
                    groupName + " (" + groupStatus + ") · " + memberCount + " members",
                    Toast.LENGTH_SHORT
            ).show());
        }

        if (btAttachFile != null) {
            btAttachFile.setOnClickListener(v ->
                    Toast.makeText(this, "Attach file for group #" + groupId, Toast.LENGTH_SHORT).show()
            );
        }

        if (etMsg != null) {
            etMsg.setOnEditorActionListener((v, actionId, event) -> {
                if (actionId == EditorInfo.IME_ACTION_SEND) {
                    sendAndSaveMessage();
                    return true;
                }
                return false;
            });
        }

        if (btSendMsg != null) {
            btSendMsg.setOnClickListener(v -> sendAndSaveMessage());
        }
    }

    private void sendAndSaveMessage() {
        String content = etMsg != null ? etMsg.getText().toString().trim() : "";
        if (TextUtils.isEmpty(content)) {
            Toast.makeText(this, "Please enter a message", Toast.LENGTH_SHORT).show();
            return;
        }

        String sender = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Student";
        String timestamp = new SimpleDateFormat("HH:mm", Locale.getDefault()).format(new Date());

        if (groupId >= 0) {
            long rowId = METAdbHelper.insertChatMessage(
                    groupId,
                    currentUserId,
                    sender,
                    content,
                    timestamp
            );
            if (rowId == -1) {
                Toast.makeText(this, "Failed to save message to DB", Toast.LENGTH_SHORT).show();
                return;
            }
        }

        messages.add(sender + ": " + content + " (" + timestamp + ")");
        if (messageAdapter != null) {
            messageAdapter.notifyItemInserted(messages.size() - 1);
        }
        if (rvMessages != null && !messages.isEmpty()) {
            rvMessages.scrollToPosition(messages.size() - 1);
        }
        if (etMsg != null) {
            etMsg.setText("");
        }
    }

    private void loadGroupRoomInfo() {
        if (groupId < 0) return;

        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        String sql = "SELECT g.name, COALESCE(g.status, '') AS status, COALESCE(p.name, '') AS project_name, " +
                "(SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.id) AS member_count " +
                "FROM \"groups\" g " +
                "LEFT JOIN projects p ON p.id = g.project_id " +
                "WHERE g.id = ? LIMIT 1";

        try (Cursor cursor = db.rawQuery(sql, new String[]{String.valueOf(groupId)})) {
            if (cursor.moveToFirst()) {
                String dbGroupName = cursor.getString(cursor.getColumnIndexOrThrow("name"));
                String dbStatus = cursor.getString(cursor.getColumnIndexOrThrow("status"));
                String dbProjectName = cursor.getString(cursor.getColumnIndexOrThrow("project_name"));
                memberCount = cursor.getInt(cursor.getColumnIndexOrThrow("member_count"));

                if (!TextUtils.isEmpty(dbGroupName)) groupName = dbGroupName;
                if (!TextUtils.isEmpty(dbStatus)) groupStatus = dbStatus;
                if (!TextUtils.isEmpty(dbProjectName)) projectName = dbProjectName;
            }
        } catch (Exception ignored) {
            // 保留 Intent 傳入資訊
        }
    }

    private void bindRoomHeader() {
        if (tvRoomTitle != null) {
            tvRoomTitle.setText(!TextUtils.isEmpty(groupName) ? groupName : "Chat Room #" + groupId);
        }
        if (tvRoomSubtitle != null) {
            String proj = !TextUtils.isEmpty(projectName) ? projectName : "Project";
            tvRoomSubtitle.setText(proj + " · " + memberCount + " members");
        }
    }

    private void loadMessagesFromDb() {
        messages.clear();
        String title = !TextUtils.isEmpty(groupName) ? groupName : "Chat Room #" + groupId;
        String displayUser = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Student";
        messages.add("System: Joined " + title + " as " + displayUser);

        if (groupId >= 0) {
            SQLiteDatabase db = METAdbHelper.getReadableDatabase();
            String sql = "SELECT sender_name, content, COALESCE(created_at, '') AS created_at " +
                    "FROM chat_messages WHERE group_id = ? ORDER BY id ASC";
            try (Cursor cursor = db.rawQuery(sql, new String[]{String.valueOf(groupId)})) {
                while (cursor.moveToNext()) {
                    String sender = cursor.getString(cursor.getColumnIndexOrThrow("sender_name"));
                    String content = cursor.getString(cursor.getColumnIndexOrThrow("content"));
                    String time = cursor.getString(cursor.getColumnIndexOrThrow("created_at"));
                    String line = sender + ": " + content;
                    if (!TextUtils.isEmpty(time)) {
                        line += " (" + time + ")";
                    }
                    messages.add(line);
                }
            } catch (Exception e) {
                Toast.makeText(this, "Load messages error: " + e.getMessage(), Toast.LENGTH_SHORT).show();
            }
        }

        if (messageAdapter != null) {
            messageAdapter.notifyDataSetChanged();
        }
        if (rvMessages != null && !messages.isEmpty()) {
            rvMessages.scrollToPosition(messages.size() - 1);
        }
    }

    private static class MessageAdapter extends RecyclerView.Adapter<MessageAdapter.MessageViewHolder> {

        private final List<String> items;

        MessageAdapter(List<String> items) {
            this.items = items;
        }

        @NonNull
        @Override
        public MessageViewHolder onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            View view = LayoutInflater.from(parent.getContext())
                    .inflate(android.R.layout.simple_list_item_1, parent, false);
            return new MessageViewHolder(view);
        }

        @Override
        public void onBindViewHolder(@NonNull MessageViewHolder holder, int position) {
            holder.textView.setText(items.get(position));
        }

        @Override
        public int getItemCount() {
            return items.size();
        }

        static class MessageViewHolder extends RecyclerView.ViewHolder {
            final TextView textView;

            MessageViewHolder(@NonNull View itemView) {
                super(itemView);
                textView = itemView.findViewById(android.R.id.text1);
            }
        }
    }
}
