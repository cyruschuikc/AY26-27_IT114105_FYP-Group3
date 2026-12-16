package com.example.teambox_alpha;

import android.app.AlertDialog;
import android.content.ContentValues;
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
import android.widget.BaseAdapter;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ListView;
import android.widget.Spinner;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import com.google.android.material.floatingactionbutton.FloatingActionButton;

import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.List;
import java.util.Locale;

public class TeacherFilesActivity extends AppCompatActivity {

    private static final String[] REVIEW_STATUSES = {
            "Pending Review", "Approved", "Needs Revision"
    };

    private TeamBoxMetaDBhelper metaDbHelper;

    private int currentUserId = -1;
    private int currentTeacherId = -1;
    private int currentTwoFaEnabled = 1;
    private boolean isRootMode = false;
    private String rootTargetPortal = LoginActivity.PORTAL_TEACHER;
    private int selectedProjectId = -1;
    private int projectFilterId = -1;
    private String currentUsername = "";
    private String currentEmail = "";
    private String currentRole = "";
    private String currentAvatarUrl = "";

    private TextView tvTchFilesScope;
    private TextView tvTchFilesCountBadge;
    private Spinner spTchFilesProjectFilter;
    private EditText etTchSearchFile;
    private Button btnTchFileFilterAll;
    private Button btnTchFileFilterPending;
    private Button btnTchFileFilterApproved;
    private Button btnTchFileFilterRevision;
    private ListView lvTeacherFiles;
    private LinearLayout llTchFilesEmpty;
    private FloatingActionButton fabTchAddFileNote;

    private String activeStatusFilter = "All";
    private String activeSearchQuery = "";

    private final List<ProjectOption> projectOptions = new ArrayList<>();
    private final List<TeacherFileRecord> allFiles = new ArrayList<>();
    private final List<TeacherFileRecord> displayedFiles = new ArrayList<>();
    private TeacherFileAdapter adapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_teacher_files);

        View rootView = findViewById(R.id.flTeacherFilesRoot);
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
        loadSessionExtras(getIntent());
        resolveTeacherIdIfNeeded();
        initViews();
        setupListeners();
        loadProjectFilterOptions();
        reloadFilesAndList();
    }

    @Override
    protected void onNewIntent(@NonNull Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        loadSessionExtras(intent);
        resolveTeacherIdIfNeeded();
        if (tvTchFilesScope != null) {
            String actor = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
            tvTchFilesScope.setText(actor + (isRootMode ? " [ROOT]" : "") + " · Submissions · Approvals · Feedback");
        }
        loadProjectFilterOptions();
        reloadFilesAndList();
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (metaDbHelper != null) {
            resolveTeacherIdIfNeeded();
            reloadFilesAndList();
        }
    }

    private void loadSessionExtras(Intent intent) {
        SharedPreferences prefs = getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE);

        currentUserId = intent != null
                ? intent.getIntExtra(LoginActivity.KEY_USER_ID, prefs.getInt(LoginActivity.KEY_USER_ID, -1))
                : prefs.getInt(LoginActivity.KEY_USER_ID, -1);
        currentTeacherId = intent != null
                ? intent.getIntExtra(VerifyActivity.EXTRA_TEACHER_ID, prefs.getInt(VerifyActivity.EXTRA_TEACHER_ID, -1))
                : prefs.getInt(VerifyActivity.EXTRA_TEACHER_ID, -1);
        currentTwoFaEnabled = intent != null
                ? intent.getIntExtra(LoginActivity.KEY_TWO_FA_ENABLED, prefs.getInt(LoginActivity.KEY_TWO_FA_ENABLED, 1))
                : prefs.getInt(LoginActivity.KEY_TWO_FA_ENABLED, 1);
        isRootMode = intent != null
                ? intent.getBooleanExtra(LoginActivity.EXTRA_IS_ROOT_MODE, prefs.getBoolean(LoginActivity.EXTRA_IS_ROOT_MODE, false))
                : prefs.getBoolean(LoginActivity.EXTRA_IS_ROOT_MODE, false);

        String extraPortal = intent != null ? intent.getStringExtra(LoginActivity.EXTRA_ROOT_TARGET_PORTAL) : null;
        rootTargetPortal = !TextUtils.isEmpty(extraPortal)
                ? extraPortal
                : prefs.getString(LoginActivity.KEY_ROOT_TARGET_PORTAL, LoginActivity.PORTAL_TEACHER);

        int prefProjectId = prefs.getInt(StuHomeActivity.EXTRA_PROJECT_ID, -1);
        int intentProjectId = intent != null ? intent.getIntExtra(StuHomeActivity.EXTRA_PROJECT_ID, -1) : -1;
        selectedProjectId = prefProjectId >= 0 ? prefProjectId : intentProjectId;
        projectFilterId = selectedProjectId;

        currentUsername = intent != null ? intent.getStringExtra(LoginActivity.KEY_USER_USERNAME) : null;
        if (TextUtils.isEmpty(currentUsername)) {
            currentUsername = prefs.getString(LoginActivity.KEY_USER_USERNAME, "");
        }
        currentEmail = intent != null ? intent.getStringExtra(LoginActivity.KEY_USER_EMAIL) : null;
        if (TextUtils.isEmpty(currentEmail)) {
            currentEmail = prefs.getString(LoginActivity.KEY_USER_EMAIL, "");
        }
        currentRole = intent != null ? intent.getStringExtra(LoginActivity.KEY_USER_ROLE) : null;
        if (TextUtils.isEmpty(currentRole)) {
            currentRole = prefs.getString(LoginActivity.KEY_USER_ROLE, "");
        }
        currentAvatarUrl = intent != null ? intent.getStringExtra(LoginActivity.KEY_USER_AVATAR_URL) : null;
        if (TextUtils.isEmpty(currentAvatarUrl)) {
            currentAvatarUrl = prefs.getString(LoginActivity.KEY_USER_AVATAR_URL, "");
        }
    }

    private void resolveTeacherIdIfNeeded() {
        if (currentUserId < 0 || metaDbHelper == null) {
            return;
        }
        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        try (Cursor c = db.rawQuery(
                "SELECT id FROM teachers WHERE user_id = ? LIMIT 1",
                new String[]{String.valueOf(currentUserId)}
        )) {
            if (c.moveToFirst()) {
                currentTeacherId = c.getInt(0);
            }
        } catch (Exception ignored) {
        }
    }

    private void initViews() {
        tvTchFilesScope = findViewById(R.id.tvTchFilesScope);
        tvTchFilesCountBadge = findViewById(R.id.tvTchFilesCountBadge);
        spTchFilesProjectFilter = findViewById(R.id.spTchFilesProjectFilter);
        etTchSearchFile = findViewById(R.id.etTchSearchFile);
        btnTchFileFilterAll = findViewById(R.id.btnTchFileFilterAll);
        btnTchFileFilterPending = findViewById(R.id.btnTchFileFilterPending);
        btnTchFileFilterApproved = findViewById(R.id.btnTchFileFilterApproved);
        btnTchFileFilterRevision = findViewById(R.id.btnTchFileFilterRevision);
        lvTeacherFiles = findViewById(R.id.lvTeacherFiles);
        llTchFilesEmpty = findViewById(R.id.llTchFilesEmpty);
        fabTchAddFileNote = findViewById(R.id.fabTchAddFileNote);

        if (tvTchFilesScope != null) {
            String actor = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
            tvTchFilesScope.setText(actor + (isRootMode ? " [ROOT]" : "") + " · Submissions · Approvals · Feedback");
        }

        adapter = new TeacherFileAdapter();
        if (lvTeacherFiles != null) {
            lvTeacherFiles.setAdapter(adapter);
            if (llTchFilesEmpty != null) {
                lvTeacherFiles.setEmptyView(llTchFilesEmpty);
            }
        }
    }

    private void setupListeners() {
        if (spTchFilesProjectFilter != null) {
            spTchFilesProjectFilter.setOnItemSelectedListener(new AdapterView.OnItemSelectedListener() {
                @Override
                public void onItemSelected(AdapterView<?> parent, View view, int position, long id) {
                    if (position >= 0 && position < projectOptions.size()) {
                        int chosenId = projectOptions.get(position).id;
                        projectFilterId = chosenId;
                        if (chosenId >= 0) {
                            persistSelectedProject(chosenId);
                        }
                        reloadFilesAndList();
                    }
                }

                @Override
                public void onNothingSelected(AdapterView<?> parent) {
                }
            });
        }

        if (btnTchFileFilterAll != null) {
            btnTchFileFilterAll.setOnClickListener(v -> {
                activeStatusFilter = "All";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchFileFilterPending != null) {
            btnTchFileFilterPending.setOnClickListener(v -> {
                activeStatusFilter = "Pending Review";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchFileFilterApproved != null) {
            btnTchFileFilterApproved.setOnClickListener(v -> {
                activeStatusFilter = "Approved";
                updateFilterStyles();
                applyFilters();
            });
        }
        if (btnTchFileFilterRevision != null) {
            btnTchFileFilterRevision.setOnClickListener(v -> {
                activeStatusFilter = "Needs Revision";
                updateFilterStyles();
                applyFilters();
            });
        }

        if (etTchSearchFile != null) {
            etTchSearchFile.addTextChangedListener(new TextWatcher() {
                @Override
                public void beforeTextChanged(CharSequence s, int start, int count, int after) {
                }

                @Override
                public void onTextChanged(CharSequence s, int start, int before, int count) {
                    activeSearchQuery = s != null ? s.toString().trim().toLowerCase(Locale.ROOT) : "";
                    applyFilters();
                }

                @Override
                public void afterTextChanged(Editable s) {
                }
            });
        }

        if (lvTeacherFiles != null) {
            lvTeacherFiles.setOnItemClickListener((parent, view, position, id) -> {
                if (position < 0 || position >= displayedFiles.size()) return;
                TeacherFileRecord item = displayedFiles.get(position);
                persistSelectedProject(item.projectId);
                showFileDetailDialog(item);
            });
        }

        if (fabTchAddFileNote != null) {
            fabTchAddFileNote.setOnClickListener(v -> showAddFileRecordDialog());
        }

        updateFilterStyles();
    }

    private void updateFilterStyles() {
        styleFilterButton(btnTchFileFilterAll, "All".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchFileFilterPending, "Pending Review".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchFileFilterApproved, "Approved".equalsIgnoreCase(activeStatusFilter));
        styleFilterButton(btnTchFileFilterRevision, "Needs Revision".equalsIgnoreCase(activeStatusFilter));
    }

    private void styleFilterButton(Button btn, boolean active) {
        if (btn == null) return;
        if (active) {
            btn.setBackgroundTintList(android.content.res.ColorStateList.valueOf(Color.parseColor("#FFFFFF")));
            btn.setTextColor(Color.parseColor("#004C99"));
        } else {
            btn.setBackgroundTintList(android.content.res.ColorStateList.valueOf(Color.parseColor("#1E60A8")));
            btn.setTextColor(Color.parseColor("#E2E8F0"));
        }
    }

    private void loadProjectFilterOptions() {
        projectOptions.clear();
        projectOptions.add(new ProjectOption(-1, "All Supervised Projects"));

        if (metaDbHelper != null) {
            SQLiteDatabase db = metaDbHelper.getReadableDatabase();
            String sql;
            String[] args;
            if (currentTeacherId >= 0 && !isRootMode) {
                sql = "SELECT id, name FROM projects WHERE supervisor_id = ? ORDER BY id ASC";
                args = new String[]{String.valueOf(currentTeacherId)};
            } else {
                sql = "SELECT id, name FROM projects ORDER BY id ASC";
                args = null;
            }
            try (Cursor c = db.rawQuery(sql, args)) {
                while (c.moveToNext()) {
                    projectOptions.add(new ProjectOption(c.getInt(0), c.getString(1)));
                }
            } catch (Exception ignored) {
            }
        }

        int targetPos = 0;
        if (projectFilterId >= 0) {
            for (int i = 1; i < projectOptions.size(); i++) {
                if (projectOptions.get(i).id == projectFilterId) {
                    targetPos = i;
                    break;
                }
            }
        }
        projectFilterId = projectOptions.get(targetPos).id;

        if (spTchFilesProjectFilter != null) {
            List<String> labels = new ArrayList<>();
            for (ProjectOption opt : projectOptions) {
                labels.add(opt.name);
            }
            ArrayAdapter<String> spAdapter = new ArrayAdapter<>(
                    this, android.R.layout.simple_spinner_item, labels
            );
            spAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
            spTchFilesProjectFilter.setAdapter(spAdapter);
            spTchFilesProjectFilter.setSelection(targetPos, false);
        }
    }

    private void reloadFilesAndList() {
        loadFilesFromDb();
        applyFilters();
    }

    private void loadFilesFromDb() {
        allFiles.clear();
        if (metaDbHelper == null) return;

        SQLiteDatabase db = metaDbHelper.getReadableDatabase();
        StringBuilder sql = new StringBuilder(
                "SELECT f.id, " +
                        "f.project_id, " +
                        "COALESCE(p.name, 'Unassigned Project') AS project_name, " +
                        "f.group_id, " +
                        "COALESCE(g.name, 'General') AS group_name, " +
                        "COALESCE(f.uploader_user_id, -1) AS uploader_user_id, " +
                        "COALESCE(f.uploader_name, 'Student') AS uploader_name, " +
                        "COALESCE(f.file_name, '') AS file_name, " +
                        "COALESCE(f.file_path, '') AS file_path, " +
                        "COALESCE(f.file_type, 'PDF') AS file_type, " +
                        "COALESCE(f.file_size_kb, 0) AS file_size_kb, " +
                        "COALESCE(f.version_label, 'v1.0') AS version_label, " +
                        "COALESCE(f.review_status, 'Pending Review') AS review_status, " +
                        "COALESCE(f.uploaded_at, '') AS uploaded_at " +
                        "FROM files f " +
                        "LEFT JOIN projects p ON p.id = f.project_id " +
                        "LEFT JOIN \"groups\" g ON g.id = f.group_id " +
                        "WHERE 1=1 "
        );

        List<String> argsList = new ArrayList<>();
        if (currentTeacherId >= 0 && !isRootMode) {
            sql.append("AND p.supervisor_id = ? ");
            argsList.add(String.valueOf(currentTeacherId));
        }
        if (projectFilterId >= 0) {
            sql.append("AND f.project_id = ? ");
            argsList.add(String.valueOf(projectFilterId));
        }
        sql.append("ORDER BY f.id DESC");

        try (Cursor c = db.rawQuery(sql.toString(), argsList.toArray(new String[0]))) {
            while (c.moveToNext()) {
                allFiles.add(new TeacherFileRecord(
                        c.getInt(c.getColumnIndexOrThrow("id")),
                        c.getInt(c.getColumnIndexOrThrow("project_id")),
                        c.getString(c.getColumnIndexOrThrow("project_name")),
                        c.isNull(c.getColumnIndexOrThrow("group_id")) ? -1 : c.getInt(c.getColumnIndexOrThrow("group_id")),
                        c.getString(c.getColumnIndexOrThrow("group_name")),
                        c.getInt(c.getColumnIndexOrThrow("uploader_user_id")),
                        c.getString(c.getColumnIndexOrThrow("uploader_name")),
                        c.getString(c.getColumnIndexOrThrow("file_name")),
                        c.getString(c.getColumnIndexOrThrow("file_path")),
                        c.getString(c.getColumnIndexOrThrow("file_type")),
                        c.getInt(c.getColumnIndexOrThrow("file_size_kb")),
                        c.getString(c.getColumnIndexOrThrow("version_label")),
                        c.getString(c.getColumnIndexOrThrow("review_status")),
                        c.getString(c.getColumnIndexOrThrow("uploaded_at"))
                ));
            }
        } catch (Exception e) {
            Toast.makeText(this, "Failed to load files", Toast.LENGTH_SHORT).show();
        }
    }

    private void applyFilters() {
        displayedFiles.clear();
        for (TeacherFileRecord item : allFiles) {
            boolean matchesStatus = "All".equalsIgnoreCase(activeStatusFilter)
                    || activeStatusFilter.equalsIgnoreCase(item.reviewStatus);
            boolean matchesQuery = TextUtils.isEmpty(activeSearchQuery)
                    || item.fileName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.uploaderName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.groupName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.projectName.toLowerCase(Locale.ROOT).contains(activeSearchQuery)
                    || item.fileType.toLowerCase(Locale.ROOT).contains(activeSearchQuery);

            if (matchesStatus && matchesQuery) {
                displayedFiles.add(item);
            }
        }

        if (tvTchFilesCountBadge != null) {
            String badgeLabel = "All".equalsIgnoreCase(activeStatusFilter)
                    ? displayedFiles.size() + " All"
                    : displayedFiles.size() + " " + activeStatusFilter;
            tvTchFilesCountBadge.setText(badgeLabel);
        }

        if (adapter != null) {
            adapter.notifyDataSetChanged();
        }
    }

    private void updateFileReviewStatus(TeacherFileRecord item, String newStatus, String optionalFeedback) {
        if (metaDbHelper == null) return;

        ContentValues cv = new ContentValues();
        cv.put("review_status", newStatus);
        metaDbHelper.getWritableDatabase()
                .update("files", cv, "id = ?", new String[]{String.valueOf(item.id)});

        String now = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());
        String reviewer = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
        String msgText = "File Review [" + newStatus + "] for " + item.fileName
                + (!TextUtils.isEmpty(optionalFeedback) ? ": " + optionalFeedback : "");

        if (item.groupId >= 0) {
            metaDbHelper.insertChatMessage(
                    item.groupId,
                    currentUserId,
                    reviewer,
                    "system",
                    msgText,
                    !TextUtils.isEmpty(item.filePath) ? item.filePath : null,
                    now
            );
        }

        if (item.uploaderUserId >= 0) {
            ContentValues notifCv = new ContentValues();
            notifCv.put("user_id", item.uploaderUserId);
            notifCv.put("title", "File Review: " + newStatus);
            notifCv.put("body", item.fileName + (!TextUtils.isEmpty(optionalFeedback) ? " — " + optionalFeedback : ""));
            notifCv.put("target_type", "file");
            notifCv.put("target_id", item.id);
            notifCv.put("is_read", 0);
            notifCv.put("created_at", now);
            metaDbHelper.getWritableDatabase().insert("notifications", null, notifCv);
        }

        reloadFilesAndList();
        Toast.makeText(this, item.fileName + " -> " + newStatus, Toast.LENGTH_SHORT).show();
    }

    private void showFileFeedbackDialog(TeacherFileRecord item) {
        int pad = (int) (16 * getResources().getDisplayMetrics().density);
        LinearLayout form = new LinearLayout(this);
        form.setOrientation(LinearLayout.VERTICAL);
        form.setPadding(pad, pad, pad, pad);

        Spinner spStatus = new Spinner(this);
        ArrayAdapter<String> stAdapter = new ArrayAdapter<>(
                this, android.R.layout.simple_spinner_item, REVIEW_STATUSES
        );
        stAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spStatus.setAdapter(stAdapter);
        for (int i = 0; i < REVIEW_STATUSES.length; i++) {
            if (REVIEW_STATUSES[i].equalsIgnoreCase(item.reviewStatus)) {
                spStatus.setSelection(i);
                break;
            }
        }

        EditText etFeedback = new EditText(this);
        etFeedback.setHint("Enter review feedback or revision notes...");

        form.addView(spStatus);
        form.addView(etFeedback);

        new AlertDialog.Builder(this)
                .setTitle("Review · " + item.fileName)
                .setView(form)
                .setPositiveButton("Save", (d, w) -> {
                    String chosenStatus = (String) spStatus.getSelectedItem();
                    String feedback = etFeedback.getText().toString().trim();
                    updateFileReviewStatus(item, chosenStatus, feedback);
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    private void showFileDetailDialog(TeacherFileRecord item) {
        String info = "Project: " + item.projectName + "\n"
                + "Team: " + item.groupName + "\n"
                + "Uploader: " + item.uploaderName + "\n"
                + "Version: " + item.versionLabel + " · Type: " + item.fileType + " (" + item.fileSizeKb + " KB)\n"
                + "Path: " + (TextUtils.isEmpty(item.filePath) ? "-" : item.filePath) + "\n"
                + "Status: " + item.reviewStatus + "\n"
                + "Uploaded: " + item.uploadedAt;

        new AlertDialog.Builder(this)
                .setTitle(item.fileName)
                .setMessage(info)
                .setPositiveButton("Approve", (d, w) -> updateFileReviewStatus(item, "Approved", null))
                .setNeutralButton("Revise / Feedback", (d, w) -> showFileFeedbackDialog(item))
                .setNegativeButton("Close", null)
                .show();
    }

    private void showAddFileRecordDialog() {
        if (metaDbHelper == null) return;

        List<ProjectOption> selectableProjects = new ArrayList<>();
        for (ProjectOption opt : projectOptions) {
            if (opt.id >= 0) selectableProjects.add(opt);
        }
        if (selectableProjects.isEmpty()) {
            Toast.makeText(this, "No supervised project available", Toast.LENGTH_SHORT).show();
            return;
        }

        int pad = (int) (16 * getResources().getDisplayMetrics().density);
        LinearLayout form = new LinearLayout(this);
        form.setOrientation(LinearLayout.VERTICAL);
        form.setPadding(pad, pad, pad, pad);

        Spinner spProj = new Spinner(this);
        List<String> projNames = new ArrayList<>();
        int defaultIdx = 0;
        for (int i = 0; i < selectableProjects.size(); i++) {
            projNames.add(selectableProjects.get(i).name);
            if (selectableProjects.get(i).id == selectedProjectId) defaultIdx = i;
        }
        ArrayAdapter<String> pAdapter = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, projNames);
        pAdapter.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        spProj.setAdapter(pAdapter);
        spProj.setSelection(defaultIdx);

        EditText etFileName = new EditText(this);
        etFileName.setHint("File Name (e.g. Supervisor_Checklist_v1.pdf)");
        etFileName.setSingleLine(true);

        EditText etVersion = new EditText(this);
        etVersion.setHint("Version (e.g. v1.0)");
        etVersion.setText("v1.0");
        etVersion.setSingleLine(true);

        form.addView(spProj);
        form.addView(etFileName);
        form.addView(etVersion);

        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle("Add Reference / Review File")
                .setView(form)
                .setPositiveButton("Save", null)
                .setNegativeButton("Cancel", null)
                .create();

        dialog.setOnShowListener(d -> dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String fName = etFileName.getText().toString().trim();
            if (TextUtils.isEmpty(fName)) {
                etFileName.setError("File name is required");
                etFileName.requestFocus();
                return;
            }
            ProjectOption chosenProj = selectableProjects.get(Math.max(0, spProj.getSelectedItemPosition()));
            String ver = etVersion.getText().toString().trim();
            if (TextUtils.isEmpty(ver)) ver = "v1.0";

            String ext = "PDF";
            int dotIdx = fName.lastIndexOf('.');
            if (dotIdx >= 0 && dotIdx < fName.length() - 1) {
                ext = fName.substring(dotIdx + 1).toUpperCase(Locale.ROOT);
            }

            String uploader = !TextUtils.isEmpty(currentUsername) ? currentUsername : "Supervisor";
            String now = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.getDefault()).format(new Date());

            long rowId = metaDbHelper.insertFile(
                    chosenProj.id,
                    null,
                    null,
                    currentUserId,
                    uploader,
                    fName,
                    "files/" + fName,
                    ext,
                    128,
                    ver,
                    "Approved",
                    now
            );
            if (rowId > 0) {
                persistSelectedProject(chosenProj.id);
                reloadFilesAndList();
                dialog.dismiss();
                Toast.makeText(this, "File record added", Toast.LENGTH_SHORT).show();
            } else {
                Toast.makeText(this, "Failed to add file record", Toast.LENGTH_SHORT).show();
            }
        }));

        dialog.show();
    }

    private void persistSelectedProject(int projectId) {
        if (projectId < 0) return;
        selectedProjectId = projectId;
        getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE)
                .edit()
                .putInt(StuHomeActivity.EXTRA_PROJECT_ID, selectedProjectId)
                .apply();
    }

    private static class ProjectOption {
        final int id;
        final String name;

        ProjectOption(int id, String name) {
            this.id = id;
            this.name = name;
        }
    }

    private static class TeacherFileRecord {
        final int id;
        final int projectId;
        final String projectName;
        final int groupId;
        final String groupName;
        final int uploaderUserId;
        final String uploaderName;
        final String fileName;
        final String filePath;
        final String fileType;
        final int fileSizeKb;
        final String versionLabel;
        final String reviewStatus;
        final String uploadedAt;

        TeacherFileRecord(int id, int projectId, String projectName, int groupId, String groupName,
                          int uploaderUserId, String uploaderName, String fileName, String filePath,
                          String fileType, int fileSizeKb, String versionLabel, String reviewStatus,
                          String uploadedAt) {
            this.id = id;
            this.projectId = projectId;
            this.projectName = projectName;
            this.groupId = groupId;
            this.groupName = groupName;
            this.uploaderUserId = uploaderUserId;
            this.uploaderName = uploaderName;
            this.fileName = fileName;
            this.filePath = filePath;
            this.fileType = fileType;
            this.fileSizeKb = fileSizeKb;
            this.versionLabel = versionLabel;
            this.reviewStatus = reviewStatus;
            this.uploadedAt = uploadedAt;
        }
    }

    private class TeacherFileAdapter extends BaseAdapter {

        @Override
        public int getCount() {
            return displayedFiles.size();
        }

        @Override
        public TeacherFileRecord getItem(int position) {
            return displayedFiles.get(position);
        }

        @Override
        public long getItemId(int position) {
            return displayedFiles.get(position).id;
        }

        @Override
        public View getView(int position, View convertView, ViewGroup parent) {
            View row = convertView;
            if (row == null) {
                row = LayoutInflater.from(parent.getContext())
                        .inflate(R.layout.item_teacher_file, parent, false);
            }

            TeacherFileRecord item = getItem(position);

            TextView tvName = row.findViewById(R.id.tvTchFileName);
            TextView tvStatus = row.findViewById(R.id.tvTchFileReviewStatus);
            TextView tvMeta = row.findViewById(R.id.tvTchFileMeta);
            TextView tvProjTime = row.findViewById(R.id.tvTchFileProjectAndTime);
            Button btnApprove = row.findViewById(R.id.btnTchFileApprove);
            Button btnRevision = row.findViewById(R.id.btnTchFileRevision);
            Button btnFeedback = row.findViewById(R.id.btnTchFileFeedback);

            if (tvName != null) tvName.setText(item.fileName);
            if (tvStatus != null) {
                tvStatus.setText(item.reviewStatus);
                if ("Approved".equalsIgnoreCase(item.reviewStatus)) {
                    tvStatus.setBackgroundColor(Color.parseColor("#DCFCE7"));
                    tvStatus.setTextColor(Color.parseColor("#166534"));
                } else if ("Needs Revision".equalsIgnoreCase(item.reviewStatus)) {
                    tvStatus.setBackgroundColor(Color.parseColor("#FEE2E2"));
                    tvStatus.setTextColor(Color.parseColor("#991B1B"));
                } else {
                    tvStatus.setBackgroundColor(Color.parseColor("#FEF3C7"));
                    tvStatus.setTextColor(Color.parseColor("#B45309"));
                }
            }
            if (tvMeta != null) {
                tvMeta.setText("By " + item.uploaderName
                        + " · " + item.groupName
                        + " · " + item.versionLabel
                        + " · " + item.fileType + " (" + item.fileSizeKb + " KB)");
            }
            if (tvProjTime != null) {
                tvProjTime.setText("Project: " + item.projectName
                        + (!TextUtils.isEmpty(item.uploadedAt) ? " · " + item.uploadedAt : ""));
            }

            if (btnApprove != null) {
                btnApprove.setOnClickListener(v -> {
                    persistSelectedProject(item.projectId);
                    updateFileReviewStatus(item, "Approved", null);
                });
            }
            if (btnRevision != null) {
                btnRevision.setOnClickListener(v -> {
                    persistSelectedProject(item.projectId);
                    showFileFeedbackDialog(item);
                });
            }
            if (btnFeedback != null) {
                btnFeedback.setOnClickListener(v -> {
                    persistSelectedProject(item.projectId);
                    showFileFeedbackDialog(item);
                });
            }

            return row;
        }
    }
}
