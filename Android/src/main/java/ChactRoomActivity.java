package com.example.teambox_alpha;

import android.content.ContentValues;
import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.net.Uri;
import android.os.Bundle;
import android.provider.OpenableColumns;
import android.text.TextUtils;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.view.inputmethod.EditorInfo;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.ImageButton;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.activity.result.ActivityResultLauncher;
import androidx.activity.result.contract.ActivityResultContracts;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import java.io.File;
import java.io.FileOutputStream;
import java.io.InputStream;
import java.io.OutputStream;
import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.List;
import java.util.Locale;

public class ChactRoomActivity extends AppCompatActivity {

    public static final String EXTRA_GROUP_ID = "extra_group_id";
    public static final String EXTRA_GROUP_NAME = "extra_group_name";
    public static final String EXTRA_PROJECT_NAME = "extra_project_name";
    public static final String EXTRA_GROUP_STATUS = "extra_group_status";
    public static final String EXTRA_CHAT_CLEARED = "extra_chat_cleared";

    private static class ChatBubbleItem {
        final String sender;
        final String content;
        final String timestamp;
        final boolean isSystem;
        final boolean isSentByMe;

        ChatBubbleItem(String sender, String content, String timestamp, boolean isSystem, boolean isSentByMe) {
            this.sender = sender;
            this.content = content;
            this.timestamp = timestamp;
            this.isSystem = isSystem;
            this.isSentByMe = isSentByMe;
        }
    }

    private TeamBoxMetaDBhelper METAdbHelper;

    private int currentUserId = -1;
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private String currentAvatarUrl = "";
    private int currentTwoFaEnabled = 1;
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

    private final List<ChatBubbleItem> messages = new ArrayList<>();
    private MessageAdapter messageAdapter;

    private final ActivityResultLauncher<Intent> roomDetailsLauncher =
            registerForActivityResult(new ActivityResultContracts.StartActivityForResult(), result -> {
                if (result.getResultCode() == RESULT_OK) {
                    Intent data = result.getData();
                    if (data != null && data.getBooleanExtra(EXTRA_CHAT_CLEARED, false)) {
                        Toast.makeText(this, "Chat history cleared", Toast.LENGTH_SHORT).show();
                    }
                    loadGroupRoomInfo();
                    bindRoomHeader();
                    loadMessagesFromDb();
                }
            });

    private final ActivityResultLauncher<String[]> attachFileLauncher =
            registerForActivityResult(new ActivityResultContracts.OpenDocument(), uri -> {
                if (uri != null) {
                    String fileName = resolveDisplayName(uri);
                    File saved = copyAttachmentToStorage(uri, fileName);
                    String attachmentText = saved != null
                            ? "[File: " + fileName + "]"
                            : "[Attachment: " + fileName + "]";
                    persistAndAppendMessage(attachmentText);
                }
            });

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

        if (getSupportActionBar() != null) {
            getSupportActionBar().hide();
        }

        METAdbHelper = new TeamBoxMetaDBhelper(this);
        loadIncomingData(getIntent());
        initViews();
        loadGroupRoomInfo();
        bindRoomHeader();
        loadMessagesFromDb();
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
            LinearLayoutManager layoutManager = new LinearLayoutManager(this);
            layoutManager.setStackFromEnd(true);
            rvMessages.setLayoutManager(layoutManager);
            messageAdapter = new MessageAdapter(messages);
            rvMessages.setAdapter(messageAdapter);
        }

        if (btBack4 != null) {
            btBack4.setOnClickListener(v -> finish());
        }

        if (btRmInfo != null) {
            btRmInfo.setOnClickListener(v -> openChatRoomDetails());
        }

        if (btAttachFile != null) {
            btAttachFile.setOnClickListener(v -> attachFileLauncher.launch(new String[]{"*/*"}));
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

    private String resolveDisplayName(Uri uri) {
        String name = null;
        try (Cursor cursor = getContentResolver().query(uri, null, null, null, null)) {
            if (cursor != null && cursor.moveToFirst()) {
                int idx = cursor.getColumnIndex(OpenableColumns.DISPLAY_NAME);
                if (idx >= 0) {
                    name = cursor.getString(idx);
                }
            }
        } catch (Exception ignored) {
        }
        if (TextUtils.isEmpty(name)) {
            name = uri.getLastPathSegment();
        }
        return !TextUtils.isEmpty(name) ? name : "attachment";
    }

    private File copyAttachmentToStorage(Uri uri, String fileName) {
        File dir = new File(getFilesDir(), "chat_attachments");
        if (!dir.exists() && !dir.mkdirs()) {
            return null;
        }
        String safeName = fileName.replaceAll("[^a-zA-Z0-9._-]", "_");
        File dest = new File(dir, "g" + groupId + "_" + System.currentTimeMillis() + "_" + safeName);
        try (InputStream in = getContentResolver().openInputStream(uri);
             OutputStream out = new FileOutputStream(dest)) {
            if (in == null) return null;
            byte[] buf = new byte[8192];
            int len;
            while ((len = in.read(buf)) != -1) {
                out.write(buf, 0, len);
            }
            out.flush();
            return dest;
        } catch (Exception e) {
            return null;
        }
    }

    private void openChatRoomDetails() {
        Intent intent = new Intent(this, ChatRoomDetailsActivity.class);
        intent.putExtra(LoginActivity.KEY_USER_ID, currentUserId);
        intent.putExtra(LoginActivity.KEY_USER_USERNAME, currentUsername);
        intent.putExtra(LoginActivity.KEY_USER_EMAIL, currentEmail);
        intent.putExtra(LoginActivity.KEY_USER_ROLE, currentRole);
        intent.putExtra(LoginActivity.KEY_USER_AVATAR_URL, currentAvatarUrl);
        intent.putExtra(LoginActivity.KEY_TWO_FA_ENABLED, currentTwoFaEnabled);
        intent.putExtra(VerifyActivity.EXTRA_STUDENT_ID, currentStudentId);
        intent.putExtra(EXTRA_GROUP_ID, groupId);
        intent.putExtra(EXTRA_GROUP_NAME, groupName);
        intent.putExtra(EXTRA_PROJECT_NAME, projectName);
        intent.putExtra(EXTRA_GROUP_STATUS, groupStatus);
        roomDetailsLauncher.launch(intent);
    }

    private void sendAndSaveMessage() {
        String content = etMsg != null ? etMsg.getText().toString().trim() : "";
        if (TextUtils.isEmpty(content)) {
            Toast.makeText(this, "Please enter a message", Toast.LENGTH_SHORT).show();
            return;
        }

        if (persistAndAppendMessage(content) && etMsg != null) {
            etMsg.setText("");
        }
    }

    private boolean persistAndAppendMessage(String content) {
        String sender = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Student";
        String timestamp = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());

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
                return false;
            }
            notifyGroupMembers(sender, content, timestamp);
        }

        messages.add(new ChatBubbleItem(sender, content, timestamp, false, true));
        if (messageAdapter != null) {
            messageAdapter.notifyItemInserted(messages.size() - 1);
        }
        if (rvMessages != null && !messages.isEmpty()) {
            rvMessages.scrollToPosition(messages.size() - 1);
        }
        return true;
    }

    private void notifyGroupMembers(String sender, String content, String timestamp) {
        if (groupId < 0) return;
        SQLiteDatabase db = METAdbHelper.getWritableDatabase();
        String sql = "SELECT DISTINCT s.user_id " +
                "FROM group_members gm " +
                "INNER JOIN students s ON s.id = gm.student_id " +
                "WHERE gm.group_id = ? AND s.user_id != ?";
        try (Cursor cursor = db.rawQuery(sql, new String[]{String.valueOf(groupId), String.valueOf(currentUserId)})) {
            String roomLabel = !TextUtils.isEmpty(groupName) ? groupName : "Group #" + groupId;
            while (cursor.moveToNext()) {
                int targetUserId = cursor.getInt(0);
                if (targetUserId >= 0) {
                    ContentValues values = new ContentValues();
                    values.put("user_id", targetUserId);
                    values.put("title", "New Message in " + roomLabel);
                    values.put("body", sender + ": " + content);
                    values.put("target_type", "group");
                    values.put("target_id", groupId);
                    values.put("is_read", 0);
                    values.put("created_at", timestamp);
                    db.insert("notifications", null, values);
                }
            }
        } catch (Exception ignored) {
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
        }
    }

    private void bindRoomHeader() {
        if (tvRoomTitle != null) {
            tvRoomTitle.setText(!TextUtils.isEmpty(groupName) ? groupName : "Chat Room #" + groupId);
        }
        if (tvRoomSubtitle != null) {
            String proj = !TextUtils.isEmpty(projectName) ? projectName : "Project";
            String statusPart = !TextUtils.isEmpty(groupStatus) ? " · " + groupStatus : "";
            tvRoomSubtitle.setText(proj + " · " + memberCount + " members" + statusPart);
        }
    }

    private void loadMessagesFromDb() {
        messages.clear();
        String title = !TextUtils.isEmpty(groupName) ? groupName : "Chat Room #" + groupId;
        String displayUser = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Student";
        messages.add(new ChatBubbleItem(
                "System",
                "Joined " + title + " as " + displayUser,
                "",
                true,
                false
        ));

        if (groupId >= 0) {
            SQLiteDatabase db = METAdbHelper.getReadableDatabase();
            String sql = "SELECT sender_name, message_text, COALESCE(created_at, '') AS created_at " +
                    "FROM group_messages WHERE group_id = ? ORDER BY id ASC";
            try (Cursor cursor = db.rawQuery(sql, new String[]{String.valueOf(groupId)})) {
                while (cursor.moveToNext()) {
                    String sender = cursor.getString(cursor.getColumnIndexOrThrow("sender_name"));
                    String content = cursor.getString(cursor.getColumnIndexOrThrow("message_text"));
                    String time = cursor.getString(cursor.getColumnIndexOrThrow("created_at"));
                    boolean isSentByMe = !TextUtils.isEmpty(currentUsername)
                            && currentUsername.equalsIgnoreCase(sender);
                    messages.add(new ChatBubbleItem(sender, content, time, false, isSentByMe));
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

        private final List<ChatBubbleItem> items;

        MessageAdapter(List<ChatBubbleItem> items) {
            this.items = items;
        }

        @NonNull
        @Override
        public MessageViewHolder onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            View view = LayoutInflater.from(parent.getContext())
                    .inflate(R.layout.item_chat_message_bubble, parent, false);
            return new MessageViewHolder(view);
        }

        @Override
        public void onBindViewHolder(@NonNull MessageViewHolder holder, int position) {
            ChatBubbleItem item = items.get(position);

            if (item.isSystem) {
                holder.tvSystemMsg.setVisibility(View.VISIBLE);
                holder.tvSystemMsg.setText(item.content);
                holder.flReceivedBubble.setVisibility(View.GONE);
                holder.flSentBubble.setVisibility(View.GONE);
                return;
            }

            holder.tvSystemMsg.setVisibility(View.GONE);

            if (item.isSentByMe) {
                holder.flReceivedBubble.setVisibility(View.GONE);
                holder.flSentBubble.setVisibility(View.VISIBLE);
                holder.tvNsgContentSent.setText(item.content);
                holder.tvMsgTimeSent.setText(item.timestamp);
                holder.tvMsgTimeSent.setVisibility(TextUtils.isEmpty(item.timestamp) ? View.GONE : View.VISIBLE);
            } else {
                holder.flSentBubble.setVisibility(View.GONE);
                holder.flReceivedBubble.setVisibility(View.VISIBLE);
                holder.tvSender.setText(item.sender);
                holder.tvNsgContent.setText(item.content);
                holder.tvMsgTime.setText(item.timestamp);
                holder.tvMsgTime.setVisibility(TextUtils.isEmpty(item.timestamp) ? View.GONE : View.VISIBLE);
            }
        }

        @Override
        public int getItemCount() {
            return items.size();
        }

        static class MessageViewHolder extends RecyclerView.ViewHolder {
            final TextView tvSystemMsg;
            final FrameLayout flReceivedBubble;
            final TextView tvSender;
            final TextView tvNsgContent;
            final TextView tvMsgTime;
            final FrameLayout flSentBubble;
            final TextView tvNsgContentSent;
            final TextView tvMsgTimeSent;

            MessageViewHolder(@NonNull View itemView) {
                super(itemView);
                tvSystemMsg = itemView.findViewById(R.id.tvSystemMsg);
                flReceivedBubble = itemView.findViewById(R.id.flReceivedBubble);
                tvSender = itemView.findViewById(R.id.tvSender);
                tvNsgContent = itemView.findViewById(R.id.tvNsgContent);
                tvMsgTime = itemView.findViewById(R.id.tvMsgTime);
                flSentBubble = itemView.findViewById(R.id.flSentBubble);
                tvNsgContentSent = itemView.findViewById(R.id.tvNsgContentSent);
                tvMsgTimeSent = itemView.findViewById(R.id.tvMsgTimeSent);
            }
        }
    }
}
