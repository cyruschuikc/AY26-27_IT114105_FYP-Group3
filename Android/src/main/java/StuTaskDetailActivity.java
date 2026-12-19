package com.example.teambox_alpha;

import android.app.DatePickerDialog;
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
import android.widget.ArrayAdapter;
import android.widget.Button;
import android.widget.EditText;
import android.widget.ImageButton;
import android.widget.LinearLayout;
import android.widget.Spinner;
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

import com.google.android.material.chip.ChipGroup;
import com.google.android.material.textfield.TextInputEditText;
import com.google.android.material.textfield.TextInputLayout;

import java.io.File;
import java.io.FileOutputStream;
import java.io.InputStream;
import java.io.OutputStream;
import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Calendar;
import java.util.Date;
import java.util.HashSet;
import java.util.List;
import java.util.Locale;
import java.util.Set;

public class StuTaskDetailActivity extends AppCompatActivity {

    private static class AssigneeOption {
        final Integer studentId;
        final String label;

        AssigneeOption(Integer studentId, String label) {
            this.studentId = studentId;
            this.label = label;
        }

        @Override
        public String toString() {
            return label;
        }
    }

    private TeamBoxMetaDBhelper METAdbHelper;

    private int currentUserId = -1;
    private String currentUsername = "";
    private int currentStudentId = -1;
    private int projectId = -1;
    private String projectName = "";
    private int taskId = -1;
    private String taskTitle = "";
    private String taskDesc = "";
    private String taskPriority = "Medium";
    private String taskStatus = "Pending";
    private String taskDueDate = "";
    private String taskAssignee = "";
    private int initialCommentCount = 0;
    private Integer taskAssignedStudentId = null;

    private boolean isEditing = false;
    private Uri pickedFileUri = null;
    private String pickedFileName = "";

    private ImageButton btBack2;
    private ImageButton btEditTask;
    private TextView tcProjectGroup;
    private TextView tvTaskTitle;
    private TextInputLayout tilEditTaskTitle;
    private TextInputEditText etEditTaskTitle;
    private TextView tvBadgePriority;
    private TextView tvBadgeStatus;
    private ChipGroup chipGroupEditPriority;
    private TextView tvDesc;
    private TextInputLayout tilEditDesc;
    private TextInputEditText etEditDesc;
    private TextView tvAssignedTo;
    private Spinner spEditAssignedTo;
    private TextView tvCreatedBy;
    private TextView tvDueDate;
    private EditText etEditDueDate;
    private ChipGroup chipGroupDetailStatus;
    private Button btUpdateTaskStatus;

    private Button btnPickSubmissionFile;
    private TextView tvSelectedFileName;
    private TextInputEditText etSubmissionNote;
    private Button btnSubmitTaskFile;
    private TextView tvSubmittedFileCount;
    private RecyclerView rvSubmittedFiles;

    private TextView tvCommentCount;
    private RecyclerView rvTaskComments;
    private LinearLayout bottomCommentBar;
    private EditText etNewComment;
    private Button btnSendComment;
    private LinearLayout bottomEditBar;
    private Button btnCancelEdit;
    private Button btnSaveTaskEdit;

    private final List<String> comments = new ArrayList<>();
    private CommentAdapter commentAdapter;

    private final List<String> submittedFiles = new ArrayList<>();
    private CommentAdapter submittedFileAdapter;

    private final List<AssigneeOption> assigneeOptions = new ArrayList<>();
    private ArrayAdapter<AssigneeOption> assigneeAdapter;

    private final ActivityResultLauncher<String[]> filePickerLauncher =
            registerForActivityResult(new ActivityResultContracts.OpenDocument(), uri -> {
                if (uri != null) {
                    try {
                        getContentResolver().takePersistableUriPermission(
                                uri,
                                Intent.FLAG_GRANT_READ_URI_PERMISSION
                        );
                    } catch (Exception ignored) {
                    }
                    pickedFileUri = uri;
                    pickedFileName = resolveDisplayName(uri);
                    if (tvSelectedFileName != null) {
                        tvSelectedFileName.setText(pickedFileName);
                    }
                }
            });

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

        if (getSupportActionBar() != null) {
            getSupportActionBar().hide();
        }

        METAdbHelper = new TeamBoxMetaDBhelper(this);
        loadIncomingData(getIntent());
        initViews();
        loadAssigneeOptions();
        loadTaskDetailFromDb();
        bindTaskDetail();
        loadSubmittedFilesFromDb();
        loadCommentsFromDb();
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
        String incomingDesc = intent.getStringExtra(StuTasksActivity.EXTRA_TASK_DESCRIPTION);
        if (incomingDesc != null) {
            taskDesc = incomingDesc;
        }
        String incomingPriority = intent.getStringExtra(StuTasksActivity.EXTRA_TASK_PRIORITY);
        if (!TextUtils.isEmpty(incomingPriority)) {
            taskPriority = incomingPriority;
        }
        taskStatus = intent.getStringExtra(StuTasksActivity.EXTRA_TASK_STATUS);
        if (TextUtils.isEmpty(taskStatus)) {
            taskStatus = "Pending";
        }
        taskDueDate = intent.getStringExtra(StuTasksActivity.EXTRA_TASK_DUE_DATE);
        taskAssignee = intent.getStringExtra(StuTasksActivity.EXTRA_TASK_ASSIGNEE);
        initialCommentCount = intent.getIntExtra(StuTasksActivity.EXTRA_TASK_COMMENT_COUNT, 0);
    }

    private void initViews() {
        btBack2 = findViewById(R.id.btBack2);
        btEditTask = findViewById(R.id.btEditTask);
        tcProjectGroup = findViewById(R.id.tcProjectGroup);
        tvTaskTitle = findViewById(R.id.tvTaskTitle);
        tilEditTaskTitle = findViewById(R.id.tilEditTaskTitle);
        etEditTaskTitle = findViewById(R.id.etEditTaskTitle);
        tvBadgePriority = findViewById(R.id.tvBadgePriority);
        tvBadgeStatus = findViewById(R.id.tvBadgeStatus);
        chipGroupEditPriority = findViewById(R.id.chipGroupEditPriority);
        tvDesc = findViewById(R.id.tvDesc);
        tilEditDesc = findViewById(R.id.tilEditDesc);
        etEditDesc = findViewById(R.id.etEditDesc);
        tvAssignedTo = findViewById(R.id.tvAssignedTo);
        spEditAssignedTo = findViewById(R.id.spEditAssignedTo);
        tvCreatedBy = findViewById(R.id.tvCreatedBy);
        tvDueDate = findViewById(R.id.tvDueDate);
        etEditDueDate = findViewById(R.id.etEditDueDate);
        chipGroupDetailStatus = findViewById(R.id.chipGroupDetailStatus);
        btUpdateTaskStatus = findViewById(R.id.btUpdateTaskStatus);

        btnPickSubmissionFile = findViewById(R.id.btnPickSubmissionFile);
        tvSelectedFileName = findViewById(R.id.tvSelectedFileName);
        etSubmissionNote = findViewById(R.id.etSubmissionNote);
        btnSubmitTaskFile = findViewById(R.id.btnSubmitTaskFile);
        tvSubmittedFileCount = findViewById(R.id.tvSubmittedFileCount);
        rvSubmittedFiles = findViewById(R.id.rvSubmittedFiles);

        tvCommentCount = findViewById(R.id.tvCommentCount);
        rvTaskComments = findViewById(R.id.rvTaskComments);
        bottomCommentBar = findViewById(R.id.bottomCommentBar);
        etNewComment = findViewById(R.id.etNewComment);
        btnSendComment = findViewById(R.id.btnSendComment);
        bottomEditBar = findViewById(R.id.bottomEditBar);
        btnCancelEdit = findViewById(R.id.btnCancelEdit);
        btnSaveTaskEdit = findViewById(R.id.btnSaveTaskEdit);

        if (tvCommentCount != null) {
            tvCommentCount.setText(initialCommentCount + (initialCommentCount == 1 ? " comment" : " comments"));
        }

        if (rvSubmittedFiles != null) {
            rvSubmittedFiles.setLayoutManager(new LinearLayoutManager(this));
            submittedFileAdapter = new CommentAdapter(submittedFiles);
            rvSubmittedFiles.setAdapter(submittedFileAdapter);
        }

        if (rvTaskComments != null) {
            rvTaskComments.setLayoutManager(new LinearLayoutManager(this));
            commentAdapter = new CommentAdapter(comments);
            rvTaskComments.setAdapter(commentAdapter);
        }

        if (spEditAssignedTo != null) {
            assigneeAdapter = new ArrayAdapter<>(
                    this,
                    android.R.layout.simple_spinner_item,
                    assigneeOptions
            );
            assigneeAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
            spEditAssignedTo.setAdapter(assigneeAdapter);
        }

        if (btBack2 != null) {
            btBack2.setOnClickListener(v -> finish());
        }

        if (btEditTask != null) {
            btEditTask.setOnClickListener(v -> {
                if (!isEditing) {
                    enterEditMode();
                } else {
                    exitEditMode();
                }
            });
        }

        if (etEditDueDate != null) {
            etEditDueDate.setOnClickListener(v -> showDatePickerDialog());
        }

        if (btnCancelEdit != null) {
            btnCancelEdit.setOnClickListener(v -> exitEditMode());
        }

        if (btnSaveTaskEdit != null) {
            btnSaveTaskEdit.setOnClickListener(v -> saveEditedTask());
        }

        if (btUpdateTaskStatus != null) {
            btUpdateTaskStatus.setOnClickListener(v -> saveUpdatedStatus());
        }

        if (btnPickSubmissionFile != null) {
            btnPickSubmissionFile.setOnClickListener(v ->
                    filePickerLauncher.launch(new String[]{"*/*"})
            );
        }

        if (btnSubmitTaskFile != null) {
            btnSubmitTaskFile.setOnClickListener(v -> submitTaskFile());
        }

        if (btnSendComment != null) {
            btnSendComment.setOnClickListener(v -> sendAndSaveComment());
        }
    }

    private String resolveDisplayName(Uri uri) {
        String name = null;
        try (Cursor cursor = getContentResolver().query(uri, null, null, null, null)) {
            if (cursor != null && cursor.moveToFirst()) {
                int nameIdx = cursor.getColumnIndex(OpenableColumns.DISPLAY_NAME);
                if (nameIdx >= 0) {
                    name = cursor.getString(nameIdx);
                }
            }
        } catch (Exception ignored) {
        }
        if (TextUtils.isEmpty(name)) {
            name = uri.getLastPathSegment();
        }
        if (TextUtils.isEmpty(name)) {
            name = "submitted_file";
        }
        return name;
    }

    private File copyPickedFileToAppStorage(Uri uri, String fileName) {
        if (uri == null) return null;
        File dir = new File(getFilesDir(), "task_submissions");
        if (!dir.exists() && !dir.mkdirs()) {
            return null;
        }
        String safeName = fileName.replaceAll("[^a-zA-Z0-9._-]", "_");
        String storedName = "t" + taskId + "_" + System.currentTimeMillis() + "_" + safeName;
        File outFile = new File(dir, storedName);

        try (InputStream in = getContentResolver().openInputStream(uri);
             OutputStream out = new FileOutputStream(outFile)) {
            if (in == null) return null;
            byte[] buffer = new byte[8192];
            int len;
            while ((len = in.read(buffer)) != -1) {
                out.write(buffer, 0, len);
            }
            out.flush();
            return outFile;
        } catch (Exception e) {
            return null;
        }
    }

    private Set<String> getTableColumns(SQLiteDatabase db, String tableName) {
        Set<String> cols = new HashSet<>();
        try (Cursor c = db.rawQuery("PRAGMA table_info(" + tableName + ")", null)) {
            while (c.moveToNext()) {
                int idx = c.getColumnIndex("name");
                if (idx >= 0) {
                    cols.add(c.getString(idx).toLowerCase(Locale.ROOT));
                }
            }
        } catch (Exception ignored) {
        }
        return cols;
    }

    private void submitTaskFile() {
        if (pickedFileUri == null) {
            Toast.makeText(this, "Please choose a file first", Toast.LENGTH_SHORT).show();
            return;
        }
        if (taskId < 0) {
            Toast.makeText(this, "Invalid task ID", Toast.LENGTH_SHORT).show();
            return;
        }

        File storedFile = copyPickedFileToAppStorage(pickedFileUri, pickedFileName);
        if (storedFile == null || !storedFile.exists()) {
            Toast.makeText(this, "Failed to read or save selected file", Toast.LENGTH_SHORT).show();
            return;
        }

        String note = etSubmissionNote != null && etSubmissionNote.getText() != null
                ? etSubmissionNote.getText().toString().trim()
                : "";
        String submitter = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Student";
        String timestamp = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());

        SQLiteDatabase db = METAdbHelper.getWritableDatabase();
        String targetTable = null;
        Set<String> cols = getTableColumns(db, "files");
        if (!cols.isEmpty()) {
            targetTable = "files";
        } else {
            cols = getTableColumns(db, "project_files");
            if (!cols.isEmpty()) {
                targetTable = "project_files";
            }
        }

        if (targetTable != null) {
            ContentValues values = new ContentValues();
            if (cols.contains("project_id") && projectId >= 0) {
                values.put("project_id", projectId);
            }
            if (cols.contains("task_id")) {
                values.put("task_id", taskId);
            }
            if (cols.contains("uploaded_by_user_id") && currentUserId >= 0) {
                values.put("uploaded_by_user_id", currentUserId);
            }
            if (cols.contains("uploader_name")) {
                values.put("uploader_name", submitter);
            }
            if (cols.contains("file_name")) {
                values.put("file_name", pickedFileName);
            }
            if (cols.contains("file_path")) {
                values.put("file_path", storedFile.getAbsolutePath());
            }
            if (cols.contains("file_size")) {
                values.put("file_size", storedFile.length());
            }
            if (cols.contains("note")) {
                values.put("note", note);
            }
            if (cols.contains("review_status")) {
                values.put("review_status", "Pending Review");
            }
            if (cols.contains("created_at")) {
                values.put("created_at", timestamp);
            } else if (cols.contains("uploaded_at")) {
                values.put("uploaded_at", timestamp);
            }
            db.insert(targetTable, null, values);
        }

        notifyAssigneeIfNeeded(
                taskAssignedStudentId,
                "New File Submitted",
                submitter + " submitted \"" + pickedFileName + "\" for \"" + taskTitle + "\"."
        );

        pickedFileUri = null;
        pickedFileName = "";
        if (tvSelectedFileName != null) {
            tvSelectedFileName.setText("No file selected");
        }
        if (etSubmissionNote != null) {
            etSubmissionNote.setText("");
        }

        loadSubmittedFilesFromDb();
        setResult(RESULT_OK);
        Toast.makeText(this, "File submitted", Toast.LENGTH_SHORT).show();
    }

    private void loadSubmittedFilesFromDb() {
        submittedFiles.clear();
        if (taskId >= 0 && METAdbHelper != null) {
            SQLiteDatabase db = METAdbHelper.getReadableDatabase();
            String table = null;
            Set<String> cols = getTableColumns(db, "files");
            if (!cols.isEmpty() && cols.contains("task_id")) {
                table = "files";
            } else {
                cols = getTableColumns(db, "project_files");
                if (!cols.isEmpty() && cols.contains("task_id")) {
                    table = "project_files";
                }
            }

            if (table != null) {
                String nameCol = cols.contains("file_name") ? "file_name" : "id";
                String statusCol = cols.contains("review_status") ? "review_status" : "'Pending Review'";
                String timeCol = cols.contains("created_at") ? "created_at"
                        : (cols.contains("uploaded_at") ? "uploaded_at" : "''");

                String sql = "SELECT " + nameCol + " AS fname, " + statusCol + " AS rstatus, " + timeCol + " AS ftime " +
                        "FROM " + table + " WHERE task_id = ? ORDER BY id DESC";
                try (Cursor cursor = db.rawQuery(sql, new String[]{String.valueOf(taskId)})) {
                    while (cursor.moveToNext()) {
                        String fname = cursor.getString(0);
                        String rstatus = cursor.getString(1);
                        String ftime = cursor.getString(2);
                        StringBuilder line = new StringBuilder(fname);
                        if (!TextUtils.isEmpty(rstatus)) {
                            line.append(" [").append(rstatus).append("]");
                        }
                        if (!TextUtils.isEmpty(ftime)) {
                            line.append(" · ").append(ftime);
                        }
                        submittedFiles.add(line.toString());
                    }
                } catch (Exception ignored) {
                }
            }
        }

        if (tvSubmittedFileCount != null) {
            int count = submittedFiles.size();
            tvSubmittedFileCount.setText(count + (count == 1 ? " file" : " files"));
        }
        if (submittedFileAdapter != null) {
            submittedFileAdapter.notifyDataSetChanged();
        }
    }

    private void loadAssigneeOptions() {
        assigneeOptions.clear();
        assigneeOptions.add(new AssigneeOption(null, "Unassigned"));

        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        String sql = projectId > 0
                ? "SELECT DISTINCT s.id, u.username " +
                "FROM group_members gm " +
                "INNER JOIN \"groups\" g ON g.id = gm.group_id " +
                "INNER JOIN students s ON s.id = gm.student_id " +
                "INNER JOIN users u ON u.id = s.user_id " +
                "WHERE g.project_id = ? ORDER BY s.id ASC"
                : "SELECT s.id, u.username " +
                "FROM students s " +
                "INNER JOIN users u ON u.id = s.user_id " +
                "ORDER BY s.id ASC";

        String[] args = projectId > 0 ? new String[]{String.valueOf(projectId)} : null;
        try (Cursor cursor = db.rawQuery(sql, args)) {
            while (cursor.moveToNext()) {
                int sid = cursor.getInt(0);
                String uname = cursor.getString(1);
                assigneeOptions.add(new AssigneeOption(sid, uname));
            }
        } catch (Exception ignored) {
        }

        if (assigneeAdapter != null) {
            assigneeAdapter.notifyDataSetChanged();
        }
    }

    private void loadTaskDetailFromDb() {
        if (taskId < 0) return;

        SQLiteDatabase db = METAdbHelper.getReadableDatabase();
        String sql = "SELECT t.project_id, t.assigned_student_id, t.title, " +
                "COALESCE(t.description, '') AS description, " +
                "COALESCE(t.priority, 'Medium') AS priority, " +
                "t.status, COALESCE(t.due_date, '') AS due_date, " +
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
                int dbProjId = cursor.getInt(0);
                if (dbProjId > 0 && projectId <= 0) {
                    projectId = dbProjId;
                    loadAssigneeOptions();
                }
                taskAssignedStudentId = cursor.isNull(1) ? null : cursor.getInt(1);

                String dbTitle = cursor.getString(2);
                String dbDesc = cursor.getString(3);
                String dbPriority = cursor.getString(4);
                String dbStatus = cursor.getString(5);
                String dbDueDate = cursor.getString(6);
                String dbProjName = cursor.getString(7);
                String dbGroupName = cursor.getString(8);
                String dbAssignee = cursor.getString(9);

                if (!TextUtils.isEmpty(dbTitle)) taskTitle = dbTitle;
                taskDesc = dbDesc != null ? dbDesc : "";
                if (!TextUtils.isEmpty(dbPriority)) taskPriority = dbPriority;
                if (!TextUtils.isEmpty(dbStatus)) taskStatus = dbStatus;
                if (!TextUtils.isEmpty(dbDueDate)) taskDueDate = dbDueDate;
                if (!TextUtils.isEmpty(dbProjName)) {
                    projectName = !TextUtils.isEmpty(dbGroupName)
                            ? dbProjName + " · " + dbGroupName
                            : dbProjName;
                }
                if (!TextUtils.isEmpty(dbAssignee)) {
                    taskAssignee = dbAssignee;
                } else if (taskAssignedStudentId == null) {
                    taskAssignee = "Unassigned";
                }
            }
        } catch (Exception ignored) {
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
            tvBadgePriority.setText("Priority: " + (!TextUtils.isEmpty(taskPriority) ? taskPriority : "Medium"));
        }
        if (tvBadgeStatus != null) {
            tvBadgeStatus.setText("Status: " + taskStatus);
        }
        if (tvDesc != null) {
            if (!TextUtils.isEmpty(taskDesc)) {
                tvDesc.setText(taskDesc);
            } else {
                tvDesc.setText("Task: " + taskTitle + "\nCurrent Status: " + taskStatus);
            }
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

    private void enterEditMode() {
        isEditing = true;

        if (etEditTaskTitle != null) {
            etEditTaskTitle.setText(taskTitle);
        }
        if (etEditDesc != null) {
            etEditDesc.setText(!TextUtils.isEmpty(taskDesc) ? taskDesc : "");
        }
        if (etEditDueDate != null) {
            etEditDueDate.setText(!TextUtils.isEmpty(taskDueDate) ? taskDueDate : "");
        }

        if (chipGroupEditPriority != null) {
            if ("Low".equalsIgnoreCase(taskPriority)) {
                chipGroupEditPriority.check(R.id.chipEditPriorityLow);
            } else if ("High".equalsIgnoreCase(taskPriority)) {
                chipGroupEditPriority.check(R.id.chipEditPriorityHigh);
            } else {
                chipGroupEditPriority.check(R.id.chipEditPriorityMedium);
            }
        }

        if (spEditAssignedTo != null && !assigneeOptions.isEmpty()) {
            int selectedPos = 0;
            if (taskAssignedStudentId != null) {
                for (int i = 1; i < assigneeOptions.size(); i++) {
                    if (taskAssignedStudentId.equals(assigneeOptions.get(i).studentId)) {
                        selectedPos = i;
                        break;
                    }
                }
            } else if (!TextUtils.isEmpty(taskAssignee) && !"Unassigned".equalsIgnoreCase(taskAssignee)) {
                for (int i = 1; i < assigneeOptions.size(); i++) {
                    if (taskAssignee.equalsIgnoreCase(assigneeOptions.get(i).label)) {
                        selectedPos = i;
                        break;
                    }
                }
            }
            spEditAssignedTo.setSelection(selectedPos);
        }

        if (tvTaskTitle != null) tvTaskTitle.setVisibility(View.GONE);
        if (tilEditTaskTitle != null) tilEditTaskTitle.setVisibility(View.VISIBLE);
        if (chipGroupEditPriority != null) chipGroupEditPriority.setVisibility(View.VISIBLE);
        if (tvDesc != null) tvDesc.setVisibility(View.GONE);
        if (tilEditDesc != null) tilEditDesc.setVisibility(View.VISIBLE);
        if (tvAssignedTo != null) tvAssignedTo.setVisibility(View.GONE);
        if (spEditAssignedTo != null) spEditAssignedTo.setVisibility(View.VISIBLE);
        if (tvDueDate != null) tvDueDate.setVisibility(View.GONE);
        if (etEditDueDate != null) etEditDueDate.setVisibility(View.VISIBLE);

        if (bottomCommentBar != null) bottomCommentBar.setVisibility(View.GONE);
        if (bottomEditBar != null) bottomEditBar.setVisibility(View.VISIBLE);
    }

    private void exitEditMode() {
        isEditing = false;

        if (tvTaskTitle != null) tvTaskTitle.setVisibility(View.VISIBLE);
        if (tilEditTaskTitle != null) tilEditTaskTitle.setVisibility(View.GONE);
        if (chipGroupEditPriority != null) chipGroupEditPriority.setVisibility(View.GONE);
        if (tvDesc != null) tvDesc.setVisibility(View.VISIBLE);
        if (tilEditDesc != null) tilEditDesc.setVisibility(View.GONE);
        if (tvAssignedTo != null) tvAssignedTo.setVisibility(View.VISIBLE);
        if (spEditAssignedTo != null) spEditAssignedTo.setVisibility(View.GONE);
        if (tvDueDate != null) tvDueDate.setVisibility(View.VISIBLE);
        if (etEditDueDate != null) etEditDueDate.setVisibility(View.GONE);

        if (bottomEditBar != null) bottomEditBar.setVisibility(View.GONE);
        if (bottomCommentBar != null) bottomCommentBar.setVisibility(View.VISIBLE);
    }

    private void showDatePickerDialog() {
        Calendar cal = Calendar.getInstance();
        String current = etEditDueDate != null ? etEditDueDate.getText().toString().trim() : "";
        if (!TextUtils.isEmpty(current) && current.matches("\\d{4}-\\d{2}-\\d{2}")) {
            String[] parts = current.split("-");
            cal.set(
                    Integer.parseInt(parts[0]),
                    Integer.parseInt(parts[1]) - 1,
                    Integer.parseInt(parts[2])
            );
        }

        new DatePickerDialog(
                this,
                (view, year, month, dayOfMonth) -> {
                    String formatted = String.format(
                            Locale.getDefault(),
                            "%04d-%02d-%02d",
                            year,
                            month + 1,
                            dayOfMonth
                    );
                    if (etEditDueDate != null) {
                        etEditDueDate.setText(formatted);
                    }
                },
                cal.get(Calendar.YEAR),
                cal.get(Calendar.MONTH),
                cal.get(Calendar.DAY_OF_MONTH)
        ).show();
    }

    private String getSelectedEditPriority() {
        if (chipGroupEditPriority == null) return "Medium";
        int checkedId = chipGroupEditPriority.getCheckedChipId();
        if (checkedId == R.id.chipEditPriorityLow) {
            return "Low";
        } else if (checkedId == R.id.chipEditPriorityHigh) {
            return "High";
        }
        return "Medium";
    }

    private void saveEditedTask() {
        String newTitle = etEditTaskTitle != null && etEditTaskTitle.getText() != null
                ? etEditTaskTitle.getText().toString().trim()
                : "";
        if (TextUtils.isEmpty(newTitle)) {
            if (tilEditTaskTitle != null) {
                tilEditTaskTitle.setError("Task title cannot be empty");
            }
            return;
        }
        if (tilEditTaskTitle != null) {
            tilEditTaskTitle.setError(null);
        }

        String newDesc = etEditDesc != null && etEditDesc.getText() != null
                ? etEditDesc.getText().toString().trim()
                : "";
        String newPriority = getSelectedEditPriority();
        String newDueDate = etEditDueDate != null
                ? etEditDueDate.getText().toString().trim()
                : "";

        AssigneeOption selectedAssignee = spEditAssignedTo != null
                ? (AssigneeOption) spEditAssignedTo.getSelectedItem()
                : null;
        Integer newAssigneeId = selectedAssignee != null ? selectedAssignee.studentId : null;
        String newAssigneeLabel = selectedAssignee != null ? selectedAssignee.label : "Unassigned";

        if (taskId >= 0) {
            SQLiteDatabase db = METAdbHelper.getWritableDatabase();
            ContentValues values = new ContentValues();
            values.put("title", newTitle);
            values.put("description", newDesc);
            values.put("priority", newPriority);
            values.put("due_date", TextUtils.isEmpty(newDueDate) ? null : newDueDate);
            if (newAssigneeId == null) {
                values.putNull("assigned_student_id");
            } else {
                values.put("assigned_student_id", newAssigneeId);
            }
            db.update("tasks", values, "id = ?", new String[]{String.valueOf(taskId)});
            notifyAssigneeIfNeeded(newAssigneeId, "Task Updated", currentUsername + " updated \"" + newTitle + "\".");
        }

        taskTitle = newTitle;
        taskDesc = newDesc;
        taskPriority = newPriority;
        taskDueDate = newDueDate;
        taskAssignedStudentId = newAssigneeId;
        taskAssignee = newAssigneeLabel;

        bindTaskDetail();
        exitEditMode();
        setResult(RESULT_OK);
        Toast.makeText(this, "Task #" + taskId + " updated", Toast.LENGTH_SHORT).show();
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

        notifyAssigneeIfNeeded(
                taskAssignedStudentId,
                "New Task Comment",
                author + " commented on \"" + taskTitle + "\"."
        );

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
            int count = comments.size();
            tvCommentCount.setText(count + (count == 1 ? " comment" : " comments"));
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
            notifyAssigneeIfNeeded(
                    taskAssignedStudentId,
                    "Task Status Changed",
                    currentUsername + " marked \"" + taskTitle + "\" as " + selectedStatus + "."
            );
        }

        taskStatus = selectedStatus;
        if (tvBadgeStatus != null) {
            tvBadgeStatus.setText("Status: " + taskStatus);
        }
        if (tvDesc != null && TextUtils.isEmpty(taskDesc)) {
            tvDesc.setText("Task: " + taskTitle + "\nCurrent Status: " + taskStatus);
        }

        setResult(RESULT_OK);
        Toast.makeText(this, "Status updated to " + taskStatus, Toast.LENGTH_SHORT).show();
    }

    private void notifyAssigneeIfNeeded(Integer assigneeStudentId, String title, String body) {
        if (assigneeStudentId == null || assigneeStudentId <= 0 || taskId < 0) return;
        SQLiteDatabase db = METAdbHelper.getWritableDatabase();
        try (Cursor cursor = db.rawQuery(
                "SELECT user_id FROM students WHERE id = ? LIMIT 1",
                new String[]{String.valueOf(assigneeStudentId)}
        )) {
            if (cursor.moveToFirst()) {
                int targetUserId = cursor.getInt(0);
                if (targetUserId >= 0 && targetUserId != currentUserId) {
                    String timestamp = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());
                    ContentValues values = new ContentValues();
                    values.put("user_id", targetUserId);
                    values.put("title", title);
                    values.put("body", body);
                    values.put("target_type", "task");
                    values.put("target_id", taskId);
                    values.put("is_read", 0);
                    values.put("created_at", timestamp);
                    db.insert("notifications", null, values);
                }
            }
        } catch (Exception ignored) {
        }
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
