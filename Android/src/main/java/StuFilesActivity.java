package com.example.teambox_alpha;

import android.app.AlertDialog;
import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.graphics.Color;
import android.os.Bundle;
import android.text.Editable;
import android.text.TextUtils;
import android.text.TextWatcher;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.AdapterView;
import android.widget.ArrayAdapter;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.Spinner;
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
import com.google.android.material.floatingactionbutton.ExtendedFloatingActionButton;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.Date;
import java.util.HashSet;
import java.util.List;
import java.util.Locale;
import java.util.Set;

public class StuFilesActivity extends AppCompatActivity {

    private TeamBoxMetaDBhelper metaDbHelper;
    private int currentUserId = -1;
    private int currentStudentId = -1;
    private String currentUsername = "";
    private int initialProjectId = -1;
    private int selectedProjectId = -1;
    private String selectedStatusChip = "All";
    private String searchQuery = "";

    private TextView tvFilesTitle;
    private Spinner spfProjject;
    private EditText etSearchFiles;
    private ChipGroup cgStatus;
    private RecyclerView rvStudentFiles;
    private ExtendedFloatingActionButton fabUploadFile;

    private FileAdapter fileAdapter;
    private final List<ProjectOption> projectOptions = new ArrayList<>();
    private final List<FileItem> fileItems = new ArrayList<>();

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_stu_files);

        View rootView = findViewById(R.id.flStuFiles);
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

        metaDbHelper = new TeamBoxMetaDBhelper(this);
        initViews();
        loadSession(getIntent());
        setupSearchAndChips();
        loadProjectSpinner();
        loadFilesList();
    }

    @Override
    protected void onNewIntent(@NonNull Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        loadSession(intent);
        loadProjectSpinner();
        loadFilesList();
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (metaDbHelper != null) {
            loadFilesList();
        }
    }

    private void initViews() {
        tvFilesTitle = findViewById(R.id.tv_files_title);
        spfProjject = findViewById(R.id.spfProjject);
        etSearchFiles = findViewById(R.id.et_search_files);
        cgStatus = findViewById(R.id.cgStatus);
        rvStudentFiles = findViewById(R.id.rv_student_files);
        fabUploadFile = findViewById(R.id.fab_upload_file);

        if (rvStudentFiles != null) {
            rvStudentFiles.setLayoutManager(new LinearLayoutManager(this));
            fileAdapter = new FileAdapter(fileItems, this::showFileDetailsDialog);
            rvStudentFiles.setAdapter(fileAdapter);
        }

        if (fabUploadFile != null) {
            fabUploadFile.setOnClickListener(v -> showUploadFileDialog());
        }
    }

    private void loadSession(Intent intent) {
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
        initialProjectId = intent.getIntExtra(StuHomeActivity.EXTRA_PROJECT_ID, -1);
        selectedProjectId = initialProjectId;

        if (currentStudentId < 0 && currentUserId >= 0) {
            SQLiteDatabase db = metaDbHelper.getReadableDatabase();
            try (Cursor cursor = db.rawQuery(
                    "SELECT id FROM students WHERE user_id = ? LIMIT 1",
                    new String[]{String.valueOf(currentUserId)})) {
                if (cursor.moveToFirst()) {
                    currentStudentId = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
                }
            } catch (Exception ignored) {
            }
        }

        if (tvFilesTitle != null) {
            tvFilesTitle.setText("My Uploaded Files");
        }
    }

    private void setupSearchAndChips() {
        if (etSearchFiles != null) {
            etSearchFiles.addTextChangedListener(new TextWatcher() {
                @Override
                public void beforeTextChanged(CharSequence s, int start, int count, int after) {
                }

                @Override
                public void onTextChanged(CharSequence s, int start, int before, int count) {
                    searchQuery = s != null ? s.toString().trim() : "";
                    loadFilesList();
                }

                @Override
                public void afterTextChanged(Editable s) {
                }
            });
        }

        if (cgStatus != null) {
            cgStatus.setOnCheckedStateChangeListener((group, checkedIds) -> {
                if (checkedIds == null || checkedIds.isEmpty()) {
                    selectedStatusChip = "All";
                } else {
                    int checkedId = checkedIds.get(0);
                    if (checkedId == R.id.cUnviewed) {
                        selectedStatusChip = "Unviewed";
                    } else if (checkedId == R.id.cReviewed) {
                        selectedStatusChip = "Reviewed";
                    } else {
                        selectedStatusChip = "All";
                    }
                }
                loadFilesList();
            });
        }
    }

    private void loadProjectSpinner() {
        projectOptions.clear();
        projectOptions.add(new ProjectOption(-1, "All My Files"));

        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        String sql;
        String[] args;
        if (currentStudentId >= 0) {
            sql = "SELECT DISTINCT p.id, p.name " +
                    "FROM group_members gm " +
                    "INNER JOIN \"groups\" g ON g.id = gm.group_id " +
                    "INNER JOIN projects p ON p.id = g.project_id " +
                    "WHERE gm.student_id = ? ORDER BY p.id ASC";
            args = new String[]{String.valueOf(currentStudentId)};
        } else {
            sql = "SELECT id, name FROM projects ORDER BY id ASC";
            args = null;
        }

        try (Cursor cursor = db.rawQuery(sql, args)) {
            while (cursor.moveToNext()) {
                int id = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
                String name = cursor.getString(cursor.getColumnIndexOrThrow("name"));
                projectOptions.add(new ProjectOption(id, name));
            }
        } catch (Exception ignored) {
        }

        if (spfProjject == null) return;

        List<String> labels = new ArrayList<>();
        int defaultIndex = 0;
        for (int i = 0; i < projectOptions.size(); i++) {
            ProjectOption opt = projectOptions.get(i);
            labels.add(opt.name);
            if (opt.id == initialProjectId) {
                defaultIndex = i;
            }
        }

        ArrayAdapter<String> adapter = new ArrayAdapter<>(
                this,
                android.R.layout.simple_spinner_item,
                labels
        );
        adapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spfProjject.setAdapter(adapter);
        spfProjject.setSelection(defaultIndex, false);
        if (defaultIndex < projectOptions.size()) {
            selectedProjectId = projectOptions.get(defaultIndex).id;
        }

        spfProjject.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
            @Override
            public void onItemSelected(AdapterView<?> parent, View view, int position, long id) {
                if (position >= 0 && position < projectOptions.size()) {
                    selectedProjectId = projectOptions.get(position).id;
                    loadFilesList();
                }
            }

            @Override
            public void onNothingSelected(AdapterView<?> parent) {
            }
        });
    }

    private void loadFilesList() {
        fileItems.clear();
        fileItems.addAll(queryFiles());
        if (fileAdapter != null) {
            fileAdapter.notifyDataSetChanged();
        }
    }

    private Set<String> getFilesColumns(SQLiteDatabase db) {
        Set<String> cols = new HashSet<>();
        try (Cursor c = db.rawQuery("PRAGMA table_info(files)", null)) {
            int nameIdx = c.getColumnIndex("name");
            while (c.moveToNext() && nameIdx >= 0) {
                cols.add(c.getString(nameIdx));
            }
        } catch (Exception ignored) {
        }
        return cols;
    }

    private List<FileItem> queryFiles() {
        List<FileItem> results = new ArrayList<>();
        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        Set<String> cols = getFilesColumns(db);

        String notesExpr = cols.contains("notes")
                ? "COALESCE(f.notes, '')"
                : (cols.contains("description") ? "COALESCE(f.description, '')" : "''");
        String reviewNoteExpr = cols.contains("review_note")
                ? "COALESCE(f.review_note, '')"
                : (cols.contains("supervisor_note") ? "COALESCE(f.supervisor_note, '')" : "''");

        StringBuilder sql = new StringBuilder(
                "SELECT f.id, f.project_id, COALESCE(p.name, 'Project') AS project_name, " +
                        "f.uploader_name, f.file_name, f.file_path, f.file_type, f.file_size_kb, " +
                        "f.version_label, f.review_status, f.uploaded_at, " +
                        notesExpr + " AS file_notes, " + reviewNoteExpr + " AS file_review_note " +
                        "FROM files f " +
                        "LEFT JOIN projects p ON p.id = f.project_id " +
                        "WHERE 1=1 "
        );
        List<String> args = new ArrayList<>();

        if (selectedProjectId >= 0) {
            sql.append("AND f.project_id = ? ");
            args.add(String.valueOf(selectedProjectId));
        } else if (currentStudentId >= 0) {
            sql.append("AND f.project_id IN (SELECT DISTINCT project_id FROM group_members WHERE student_id = ?) ");
            args.add(String.valueOf(currentStudentId));
        }

        if ("Unviewed".equalsIgnoreCase(selectedStatusChip)) {
            sql.append("AND f.review_status = 'Pending Review' ");
        } else if ("Reviewed".equalsIgnoreCase(selectedStatusChip)) {
            sql.append("AND f.review_status IN ('Approved', 'Needs Revision') ");
        }

        if (!TextUtils.isEmpty(searchQuery)) {
            sql.append("AND (f.file_name LIKE ? COLLATE NOCASE OR f.uploader_name LIKE ? COLLATE NOCASE OR " + notesExpr + " LIKE ? COLLATE NOCASE) ");
            String pattern = "%" + searchQuery + "%";
            args.add(pattern);
            args.add(pattern);
            args.add(pattern);
        }

        sql.append("ORDER BY f.id DESC");

        try (Cursor cursor = db.rawQuery(sql.toString(), args.toArray(new String[0]))) {
            while (cursor.moveToNext()) {
                int id = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
                int projectId = cursor.getInt(cursor.getColumnIndexOrThrow("project_id"));
                String projectName = cursor.getString(cursor.getColumnIndexOrThrow("project_name"));
                String uploaderName = cursor.getString(cursor.getColumnIndexOrThrow("uploader_name"));
                String fileName = cursor.getString(cursor.getColumnIndexOrThrow("file_name"));
                String filePath = cursor.getString(cursor.getColumnIndexOrThrow("file_path"));
                String fileType = cursor.getString(cursor.getColumnIndexOrThrow("file_type"));
                int fileSizeKb = cursor.getInt(cursor.getColumnIndexOrThrow("file_size_kb"));
                String versionLabel = cursor.getString(cursor.getColumnIndexOrThrow("version_label"));
                String reviewStatus = cursor.getString(cursor.getColumnIndexOrThrow("review_status"));
                String uploadedAt = cursor.getString(cursor.getColumnIndexOrThrow("uploaded_at"));
                String notes = cursor.getString(cursor.getColumnIndexOrThrow("file_notes"));
                String reviewNote = cursor.getString(cursor.getColumnIndexOrThrow("file_review_note"));

                if (TextUtils.isEmpty(notes)) {
                    notes = "Version " + versionLabel + " · Uploaded by " + uploaderName;
                }

                results.add(new FileItem(
                        id, projectId, projectName, uploaderName, fileName, filePath,
                        fileType, fileSizeKb, versionLabel, reviewStatus, uploadedAt,
                        notes, reviewNote
                ));
            }
        } catch (Exception ignored) {
        }

        return results;
    }

    private void showFileDetailsDialog(FileItem item) {
        StringBuilder message = new StringBuilder()
                .append("Project: ").append(item.projectName)
                .append("\nVersion: ").append(item.versionLabel)
                .append("\nType: ").append(item.fileType).append(" (").append(item.fileSizeKb).append(" KB)")
                .append("\nUploader: ").append(item.uploaderName)
                .append("\nUploaded: ").append(item.uploadedAt)
                .append("\nReview Status: ").append(item.reviewStatus)
                .append("\nNotes: ").append(item.notes)
                .append("\nStorage Path: ").append(item.filePath);

        if (!TextUtils.isEmpty(item.reviewNote)) {
            message.append("\nSupervisor Note: ").append(item.reviewNote);
        }

        new AlertDialog.Builder(this)
                .setTitle(item.fileName)
                .setMessage(message.toString())
                .setPositiveButton("Close", null)
                .show();
    }

    private void showUploadFileDialog() {
        int targetProjectId = selectedProjectId >= 0
                ? selectedProjectId
                : (projectOptions.size() > 1 ? projectOptions.get(1).id : 2);

        LinearLayout form = new LinearLayout(this);
        form.setOrientation(LinearLayout.VERTICAL);
        int pad = dpToPx(16);
        form.setPadding(pad, pad, pad, pad);

        EditText etFileName = new EditText(this);
        etFileName.setHint("File name (e.g. Interim_Report_v2.pdf)");
        form.addView(etFileName);

        EditText etVersion = new EditText(this);
        etVersion.setHint("Version label (e.g. v2.0)");
        etVersion.setText("v1.0");
        form.addView(etVersion);

        new AlertDialog.Builder(this)
                .setTitle("Upload Deliverable")
                .setView(form)
                .setPositiveButton("Save", (dialog, which) -> {
                    String fileName = etFileName.getText().toString().trim();
                    String version = etVersion.getText().toString().trim();
                    if (TextUtils.isEmpty(fileName)) {
                        Toast.makeText(this, "Please enter a file name", Toast.LENGTH_SHORT).show();
                        return;
                    }
                    if (TextUtils.isEmpty(version)) {
                        version = "v1.0";
                    }

                    String ext = "PDF";
                    int dotIdx = fileName.lastIndexOf('.');
                    if (dotIdx > 0 && dotIdx < fileName.length() - 1) {
                        ext = fileName.substring(dotIdx + 1).toUpperCase(Locale.ROOT);
                    }

                    Integer groupId = resolveGroupIdForProject(targetProjectId);
                    String now = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());
                    long rowId = metaDbHelper.insertFile(
                            targetProjectId,
                            groupId,
                            null,
                            currentUserId >= 0 ? currentUserId : 7,
                            !TextUtils.isEmpty(currentUsername) ? currentUsername : "CHUI Ka Chun",
                            fileName,
                            "files/" + fileName,
                            ext,
                            512,
                            version,
                            "Pending Review",
                            now
                    );

                    if (rowId > 0) {
                        Toast.makeText(this, "File uploaded", Toast.LENGTH_SHORT).show();
                        loadFilesList();
                    } else {
                        Toast.makeText(this, "Failed to upload file", Toast.LENGTH_SHORT).show();
                    }
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private Integer resolveGroupIdForProject(int projectId) {
        if (projectId < 0) return null;
        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        try (Cursor cursor = db.rawQuery(
                "SELECT id FROM \"groups\" WHERE project_id = ? ORDER BY id ASC LIMIT 1",
                new String[]{String.valueOf(projectId)})) {
            if (cursor.moveToFirst()) {
                return cursor.getInt(cursor.getColumnIndexOrThrow("id"));
            }
        } catch (Exception ignored) {
        }
        return null;
    }

    private int dpToPx(int dp) {
        return Math.round(dp * getResources().getDisplayMetrics().density);
    }

    private static class ProjectOption {
        final int id;
        final String name;

        ProjectOption(int id, String name) {
            this.id = id;
            this.name = name;
        }
    }

    private static class FileItem {
        final int id;
        final int projectId;
        final String projectName;
        final String uploaderName;
        final String fileName;
        final String filePath;
        final String fileType;
        final int fileSizeKb;
        final String versionLabel;
        final String reviewStatus;
        final String uploadedAt;
        final String notes;
        final String reviewNote;

        FileItem(int id, int projectId, String projectName, String uploaderName, String fileName,
                 String filePath, String fileType, int fileSizeKb, String versionLabel,
                 String reviewStatus, String uploadedAt, String notes, String reviewNote) {
            this.id = id;
            this.projectId = projectId;
            this.projectName = projectName;
            this.uploaderName = uploaderName;
            this.fileName = fileName;
            this.filePath = filePath;
            this.fileType = fileType;
            this.fileSizeKb = fileSizeKb;
            this.versionLabel = versionLabel;
            this.reviewStatus = reviewStatus;
            this.uploadedAt = uploadedAt;
            this.notes = notes;
            this.reviewNote = reviewNote;
        }
    }

    private interface OnFileClickListener {
        void onFileClick(FileItem item);
    }

    private static class FileAdapter extends RecyclerView.Adapter<FileAdapter.FileViewHolder> {

        private final List<FileItem> items;
        private final OnFileClickListener listener;

        FileAdapter(List<FileItem> items, OnFileClickListener listener) {
            this.items = items;
            this.listener = listener;
        }

        @NonNull
        @Override
        public FileViewHolder onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            View view = LayoutInflater.from(parent.getContext())
                    .inflate(R.layout.item_file_list, parent, false);
            return new FileViewHolder(view);
        }

        @Override
        public void onBindViewHolder(@NonNull FileViewHolder holder, int position) {
            FileItem item = items.get(position);
            holder.tvFileName.setText(item.fileName);
            holder.tvFileStatus.setText(item.reviewStatus);

            if ("Approved".equalsIgnoreCase(item.reviewStatus)) {
                holder.tvFileStatus.setBackgroundColor(Color.parseColor("#E6F4EA"));
                holder.tvFileStatus.setTextColor(Color.parseColor("#1E7E34"));
            } else if ("Needs Revision".equalsIgnoreCase(item.reviewStatus)) {
                holder.tvFileStatus.setBackgroundColor(Color.parseColor("#FCE8E6"));
                holder.tvFileStatus.setTextColor(Color.parseColor("#991F00"));
            } else {
                holder.tvFileStatus.setBackgroundColor(Color.parseColor("#FFF4E5"));
                holder.tvFileStatus.setTextColor(Color.parseColor("#B26A00"));
            }

            holder.tvFileMeta.setText(String.format(
                    Locale.getDefault(),
                    "%s · %s · %d KB · %s",
                    item.projectName,
                    item.fileType,
                    item.fileSizeKb,
                    item.uploadedAt
            ));
            holder.tvFileNotes.setText(item.notes);

            if (!TextUtils.isEmpty(item.reviewNote)) {
                holder.tvFileReviewNote.setVisibility(View.VISIBLE);
                holder.tvFileReviewNote.setText("Supervisor note: " + item.reviewNote);
            } else {
                holder.tvFileReviewNote.setVisibility(View.GONE);
            }

            holder.itemView.setOnClickListener(v -> {
                if (listener != null) {
                    listener.onFileClick(item);
                }
            });
        }

        @Override
        public int getItemCount() {
            return items.size();
        }

        static class FileViewHolder extends RecyclerView.ViewHolder {
            final TextView tvFileName;
            final TextView tvFileStatus;
            final TextView tvFileMeta;
            final TextView tvFileNotes;
            final TextView tvFileReviewNote;

            FileViewHolder(@NonNull View itemView) {
                super(itemView);
                tvFileName = itemView.findViewById(R.id.tv_file_name);
                tvFileStatus = itemView.findViewById(R.id.tv_file_status);
                tvFileMeta = itemView.findViewById(R.id.tv_file_meta);
                tvFileNotes = itemView.findViewById(R.id.tv_file_notes);
                tvFileReviewNote = itemView.findViewById(R.id.tv_file_review_note);
            }
        }
    }
}
