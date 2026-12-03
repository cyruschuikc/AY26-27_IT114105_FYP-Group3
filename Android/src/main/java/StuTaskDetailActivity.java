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
import android.widget.Button;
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

import com.google.android.material.chip.ChipGroup;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.List;
import java.util.Locale;

public class StuTaskDetailActivity extends AppCompatActivity {

    private TeamBoxMetaDBhelper METAdbHelper;

    private int currentUserId = -1;
    private String currentUsername = "";
    private int currentStudentId = -1;
    private int projectId = -1;
    private String projectName = "";
    private int taskId = -1;
    private String taskTitle = "";
    private String taskStatus = "Pending";
    private String taskDueDate = "";
    private String taskAssignee = "";

    private ImageButton btBack2;
    private ImageButton btEditTask;
    private TextView tcProjectGroup;
    private TextView tvTaskTitle;
    private TextView tvBadgePriority;
    private TextView tvBadgeStatus;
    private TextView tvDesc;
    private TextView tvAssignedTo;
    private TextView tvCreatedBy;
    private TextView tvDueDate;
    private ChipGroup chipGroupDetailStatus;
    private Button btUpdateTaskStatus;
    private TextView tvCommentCount;
    private RecyclerView rvTaskComments;
    private EditText etNewComment;
    private Button btnSendComment;

    private final List<String> comments = new ArrayList<>();
    private CommentAdapter commentAdapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_stu_task_detail);

        View rootView = findViewById(android.R.id.content);
        if (rootView != null) {
            ViewCompat.setOnApplyWindowInsetsListener(rootView, (v, insets) -> {
                Insets systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
                v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom);
                return insets;
            });
        }

        METAdbHelper = new TeamBoxMetaDBhelper(this);
        ensureTaskCommentsTable();
        loadIncomingData(getIntent());
        initViews();
        loadTaskDetailFromDb();
        bindTaskDetail();
        loadCommentsFromDb();
    }

    private void ensureTaskCommentsTable() {
        SQLiteDatabase db = METAdbHelper.getWritableDatabase();
        db.execSQL("CREATE TABLE IF NOT EXISTS task_comments (" +
                "id INTEGER PRIMARY KEY AUTOINCREMENT," +
                "task_id INTEGER NOT NULL," +
                "author_user_id INTEGER," +
                "author_name TEXT NOT NULL," +
                "comment_text TEXT NOT NULL," +
                "created_at TEXT DEFAULT CURRENT_TIMESTAMP," +
                "FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE" +
                ")");
        db.execSQL("CREATE INDEX IF NOT EXISTS idx_task_comments_task " +
                "ON task_comments(task_id, id)");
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

        projectId = intent.getIntExtra("project_id", -1);
        projectName = intent.getStringExtra(StuTasksActivity.EXTRA_PROJECT_NAME);
        if (TextUtils.isEmpty(projectName)) {
            projectName = "Project #" + (projectId >= 0 ? projectId : "-");
        }

        taskId = intent.getIntExtra(StuTasksActivity.EXTRA_TASK_ID, -1);
        taskTitle = intent.getStringExtra(StuTasksActivity.EXTRA_TASK_TITLE);
        taskStatus = intent.getStringExtra(StuTasksActivity.EXTRA_TASK_STATUS);
        if (TextUtils.isEmpty(taskStatus)) {
            taskStatus = "Pending";
        }
        taskDueDate = intent.getStringExtra(StuTasksActivity.EXTRA_TASK_DUE_DATE);
        taskAssignee = intent.getStringExtra(StuTasksActivity.EXTRA_TASK_ASSIGNEE);
    }

    private void initViews() {
        btBack2 = findViewById(R.id.btBack2);
        btEditTask = findViewById(R.id.btEditTask);
        tcProjectGroup = findViewById(R.id.tcProjectGroup);
        tvTaskTitle = findViewById(R.id.tvTaskTitle);
        tvBadgePriority = findViewById(R.id.tvBadgePriority);
        tvBadgeStatus = findViewById(R.id.tvBadgeStatus);
        tvDesc = findViewById(R.id.tvDesc);
        tvAssignedTo = findViewById(R.id.tvAssignedTo);
        tvCreatedBy = findViewById(R.id.tvCreatedBy);
        tvDueDate = findViewById(R.id.tvDueDate);
        chipGroupDetailStatus = findViewById(R.id.chipGroupDetailStatus);
        btUpdateTaskStatus = findViewById(R.id.btUpdateTaskStatus);
        tvCommentCount = findViewById(R.id.tvCommentCount);
        rvTaskComments = findViewById(R.id.rvTaskComments);
        etNewComment = findViewById(R.id.etNewComment);
        btnSendComment = findViewById(R.id.btnSendComment);

        if (rvTaskComments != null) {
            rvTaskComments.setLayoutManager(new LinearLayoutManager(this));
            commentAdapter = new CommentAdapter(comments);
            rvTaskComments.setAdapter(commentAdapter);
        }

        if (btBack2 != null) {
            btBack2.setOnClickListener(v -> finish());
        }

        if (btEditTask != null) {
            btEditTask.setOnClickListener(v ->
                    Toast.makeText(this, "Edit mode ready for Task #" + taskId, Toast.LENGTH_SHORT).show()
            );
        }

        if (btUpdateTaskStatus != null) {
            btUpdateTaskStatus.setOnClickListener(v -> saveUpdatedStatus());
        }

        if (btnSendComment != null) {
            btnSendComment.setOnClickListener(v -> sendAndSaveComment());
        }
    }

    private void loadTaskDetailFromDb() {
        if (taskId < 0) return;

        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        String sql = "SELECT t.title, t.status, COALESCE(t.due_date, '') AS due_date, " +
                "COALESCE(p.name, '') AS p_name, COALESCE(g.name, '') AS g_name, " +
                "COALESCE(u.username, '') AS assignee_name " +
                "FROM tasks t " +
                "LEFT JOIN projects p ON p.id = t.project_id " +
                "LEFT JOIN \"groups\" g ON g.id = t.group_id " +
                "LEFT JOIN students s ON s.id = t.assigned_student_id " +
                "LEFT JOIN users u ON u.id = s.user_id " +
                "WHERE t.id = ? LIMIT 1";

        try (Cursor cursor = db.rawQuery(sql, new String[]{String.valueOf(taskId)})) {
            if (cursor.moveToFirst()) {
                String dbTitle = cursor.getString(cursor.getColumnIndexOrThrow("title"));
                String dbStatus = cursor.getString(cursor.getColumnIndexOrThrow("status"));
                String dbDueDate = cursor.getString(cursor.getColumnIndexOrThrow("due_date"));
                String dbProjName = cursor.getString(cursor.getColumnIndexOrThrow("p_name"));
                String dbGroupName = cursor.getString(cursor.getColumnIndexOrThrow("g_name"));
                String dbAssignee = cursor.getString(cursor.getColumnIndexOrThrow("assignee_name"));

                if (!TextUtils.isEmpty(dbTitle)) taskTitle = dbTitle;
                if (!TextUtils.isEmpty(dbStatus)) taskStatus = dbStatus;
                if (!TextUtils.isEmpty(dbDueDate)) taskDueDate = dbDueDate;
                if (!TextUtils.isEmpty(dbProjName)) {
                    projectName = !TextUtils.isEmpty(dbGroupName)
                            ? dbProjName + " · " + dbGroupName
                            : dbProjName;
                }
                if (!TextUtils.isEmpty(dbAssignee)) taskAssignee = dbAssignee;
            }
        } catch (Exception ignored) {
            // 保留 Intent 傳入資訊
        }
    }

    private void bindTaskDetail() {
        if (tcProjectGroup != null) {
            tcProjectGroup.setText(projectName + " · Task #" + (taskId >= 0 ? taskId : "-"));
        }
        if (tvTaskTitle != null) {
            tvTaskTitle.setText(!TextUtils.isEmpty(taskTitle) ? taskTitle : "Task Details");
        }
        if (tvBadgePriority != null) {
            tvBadgePriority.setText("Priority: Normal");
        }
        if (tvBadgeStatus != null) {
            tvBadgeStatus.setText("Status: " + taskStatus);
        }
        if (tvDesc != null) {
            tvDesc.setText("Task: " + taskTitle + "\nCurrent Status: " + taskStatus);
        }
        if (tvAssignedTo != null) {
            tvAssignedTo.setText(!TextUtils.isEmpty(taskAssignee) ? taskAssignee : "Unassigned");
        }
        if (tvCreatedBy != null) {
            tvCreatedBy.setText(!TextUtils.isEmpty(currentUsername) ? currentUsername : "Team Member");
        }
        if (tvDueDate != null) {
            tvDueDate.setText(!TextUtils.isEmpty(taskDueDate) ? taskDueDate : "N/A");
        }

        if (chipGroupDetailStatus != null) {
            if ("Pending".equalsIgnoreCase(taskStatus)) {
                chipGroupDetailStatus.check(R.id.chipPending2);
            } else if ("Completed".equalsIgnoreCase(taskStatus)) {
                chipGroupDetailStatus.check(R.id.chipCompleted2);
            } else {
                chipGroupDetailStatus.check(R.id.chipInProgress2);
            }
        }
    }

    private void loadCommentsFromDb() {
        comments.clear();
        if (taskId >= 0) {
            SQLiteDatabase db = METAdbHelper.getReadableDatabase();
            String sql = "SELECT author_name, comment_text, COALESCE(created_at, '') AS created_at " +
                    "FROM task_comments WHERE task_id = ? ORDER BY id ASC";
            try (Cursor cursor = db.rawQuery(sql, new String[]{String.valueOf(taskId)})) {
                while (cursor.moveToNext()) {
                    String author = cursor.getString(cursor.getColumnIndexOrThrow("author_name"));
                    String text = cursor.getString(cursor.getColumnIndexOrThrow("comment_text"));
                    String time = cursor.getString(cursor.getColumnIndexOrThrow("created_at"));
                    String line = author + ": " + text;
                    if (!TextUtils.isEmpty(time)) {
                        line += " (" + time + ")";
                    }
                    comments.add(line);
                }
            } catch (Exception e) {
                Toast.makeText(this, "Load comments error: " + e.getMessage(), Toast.LENGTH_SHORT).show();
            }
        }
        updateCommentCountLabel();
        if (commentAdapter != null) {
            commentAdapter.notifyDataSetChanged();
        }
    }

    private void sendAndSaveComment() {
        String text = etNewComment != null ? etNewComment.getText().toString().trim() : "";
        if (TextUtils.isEmpty(text)) {
            Toast.makeText(this, "Please enter a comment first", Toast.LENGTH_SHORT).show();
            return;
        }
        if (taskId < 0) {
            Toast.makeText(this, "Invalid task ID", Toast.LENGTH_SHORT).show();
            return;
        }

        String author = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Student";
        String timestamp = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());

        long rowId = METAdbHelper.insertTaskComment(
                taskId,
                currentUserId,
                author,
                text,
                timestamp
        );
        if (rowId == -1) {
            Toast.makeText(this, "Failed to save comment to DB", Toast.LENGTH_SHORT).show();
            return;
        }

        comments.add(author + ": " + text + " (" + timestamp + ")");
        updateCommentCountLabel();
        if (commentAdapter != null) {
            commentAdapter.notifyItemInserted(comments.size() - 1);
        }
        if (rvTaskComments != null && !comments.isEmpty()) {
            rvTaskComments.scrollToPosition(comments.size() - 1);
        }
        if (etNewComment != null) {
            etNewComment.setText("");
        }
        Toast.makeText(this, "Comment saved", Toast.LENGTH_SHORT).show();
    }

    private void updateCommentCountLabel() {
        if (tvCommentCount != null) {
            tvCommentCount.setText(comments.size() + " comments");
        }
    }

    private void saveUpdatedStatus() {
        String selectedStatus = "In Progress";
        if (chipGroupDetailStatus != null) {
            int checkedId = chipGroupDetailStatus.getCheckedChipId();
            if (checkedId == R.id.chipPending2) {
                selectedStatus = "Pending";
            } else if (checkedId == R.id.chipCompleted2) {
                selectedStatus = "Completed";
            } else if (checkedId == R.id.chipInProgress2) {
                selectedStatus = "In Progress";
            }
        }

        if (taskId >= 0) {
            METAdbHelper.updateTaskStatus(taskId, selectedStatus);
        }

        taskStatus = selectedStatus;
        if (tvBadgeStatus != null) {
            tvBadgeStatus.setText("Status: " + taskStatus);
        }
        if (tvDesc != null) {
            tvDesc.setText("Task: " + taskTitle + "\nCurrent Status: " + taskStatus);
        }

        Toast.makeText(this, "Status updated to " + taskStatus, Toast.LENGTH_SHORT).show();
    }

    private static class CommentAdapter extends RecyclerView.Adapter<CommentAdapter.CommentViewHolder> {

        private final List<String> items;

        CommentAdapter(List<String> items) {
            this.items = items;
        }

        @NonNull
        @Override
        public CommentViewHolder onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            View view = LayoutInflater.from(parent.getContext())
                    .inflate(android.R.layout.simple_list_item_1, parent, false);
            return new CommentViewHolder(view);
        }

        @Override
        public void onBindViewHolder(@NonNull CommentViewHolder holder, int position) {
            holder.textView.setText(items.get(position));
        }

        @Override
        public int getItemCount() {
            return items.size();
        }

        static class CommentViewHolder extends RecyclerView.ViewHolder {
            final TextView textView;

            CommentViewHolder(@NonNull View itemView) {
                super(itemView);
                textView = itemView.findViewById(android.R.id.text1);
            }
        }
    }
}
