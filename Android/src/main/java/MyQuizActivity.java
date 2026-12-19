package com.example.teambox_alpha;

import android.os.Bundle;
import android.view.View;
import android.widget.FrameLayout;
import android.widget.ImageButton;
import android.widget.RadioButton;
import android.widget.RadioGroup;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.OnBackPressedCallback;
import androidx.appcompat.app.AppCompatActivity;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import com.google.android.material.button.MaterialButton;
import com.google.android.material.floatingactionbutton.ExtendedFloatingActionButton;

import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.HashMap;
import java.util.Locale;
import java.util.Map;

public class MyQuizActivity extends AppCompatActivity {

    private enum ScreenLayer { LIST, TAKE, EDITOR, STATS }

    private FrameLayout flListLayer, flTakeLayer, flEditorLayer, flStatsLayer, flLoading;
    private TextView tvHeaderTitle, tvStatsCounts, tvStatsScores;
    private ExtendedFloatingActionButton fabCreateQuiz;
    private MaterialButton btnModeToggle, btnSubmitAnswer, btnSaveQuiz;

    private ScreenLayer currentLayer = ScreenLayer.LIST;
    private boolean isTeacherOrAdmin = false;
    private long activeQuizId = -1L;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_my_quiz);

        String role = getIntent().getStringExtra("EXTRA_USER_ROLE");
        if (role == null) {
            role = getSharedPreferences("teambox_prefs", MODE_PRIVATE)
                    .getString("KEY_USER_ROLE", "student");
        }
        isTeacherOrAdmin = "teacher".equalsIgnoreCase(role) || "admin".equalsIgnoreCase(role);

        bindViews();
        setupRolePermissions();
        setupBackNavigation();
        switchLayer(ScreenLayer.LIST);
        loadQuizList();
    }

    private void bindViews() {
        flListLayer = findViewById(R.id.flQuizListLayer);
        flTakeLayer = findViewById(R.id.flQuizTakeLayer);
        flEditorLayer = findViewById(R.id.flQuizEditorLayer);
        flStatsLayer = findViewById(R.id.flQuizStatsLayer);
        flLoading = findViewById(R.id.flQuizLoadingOverlay);

        tvHeaderTitle = findViewById(R.id.tvQuizHeaderTitle);
        tvStatsCounts = findViewById(R.id.tvStatsSubmissionCounts);
        tvStatsScores = findViewById(R.id.tvStatsScoreSummary);

        fabCreateQuiz = findViewById(R.id.fabCreateQuiz);
        btnModeToggle = findViewById(R.id.btnQuizModeToggle);
        btnSubmitAnswer = findViewById(R.id.btnSubmitQuizAnswer);
        btnSaveQuiz = findViewById(R.id.btnSaveQuizConfig);

        ImageButton btBack = findViewById(R.id.btBackQuiz);
        btBack.setOnClickListener(v -> handleBack());

        RecyclerView rvQuizList = findViewById(R.id.rvQuizList);
        rvQuizList.setLayoutManager(new LinearLayoutManager(this));

        RecyclerView rvSubmissions = findViewById(R.id.rvQuizSubmissions);
        rvSubmissions.setLayoutManager(new LinearLayoutManager(this));

        fabCreateQuiz.setOnClickListener(v -> {
            activeQuizId = -1L; // 新增模式
            switchLayer(ScreenLayer.EDITOR);
        });

        btnModeToggle.setOnClickListener(v -> {
            if (!isTeacherOrAdmin || activeQuizId <= 0) return;
            if (currentLayer == ScreenLayer.STATS) {
                switchLayer(ScreenLayer.EDITOR);
            } else {
                openTeacherStats(activeQuizId);
            }
        });

        btnSubmitAnswer.setOnClickListener(v -> submitStudentQuiz());
        btnSaveQuiz.setOnClickListener(v -> saveTeacherQuizConfig());
    }

    private void setupRolePermissions() {
        fabCreateQuiz.setVisibility(isTeacherOrAdmin ? View.VISIBLE : View.GONE);
        btnModeToggle.setVisibility(View.GONE); // 選中 Quiz 後才顯示 Edit/Stats 切換
    }

    private void switchLayer(ScreenLayer target) {
        currentLayer = target;
        flListLayer.setVisibility(target == ScreenLayer.LIST ? View.VISIBLE : View.GONE);
        flTakeLayer.setVisibility(target == ScreenLayer.TAKE ? View.VISIBLE : View.GONE);
        flEditorLayer.setVisibility(target == ScreenLayer.EDITOR ? View.VISIBLE : View.GONE);
        flStatsLayer.setVisibility(target == ScreenLayer.STATS ? View.VISIBLE : View.GONE);

        switch (target) {
            case LIST:
                tvHeaderTitle.setText("My Quizzes");
                btnModeToggle.setVisibility(View.GONE);
                break;
            case TAKE:
                tvHeaderTitle.setText("Quiz Attempt");
                btnModeToggle.setVisibility(View.GONE);
                break;
            case EDITOR:
                tvHeaderTitle.setText(activeQuizId > 0 ? "Edit Quiz" : "Create Quiz");
                btnModeToggle.setVisibility(isTeacherOrAdmin && activeQuizId > 0 ? View.VISIBLE : View.GONE);
                btnModeToggle.setText("Stats");
                break;
            case STATS:
                tvHeaderTitle.setText("Quiz Statistics");
                btnModeToggle.setVisibility(isTeacherOrAdmin && activeQuizId > 0 ? View.VISIBLE : View.GONE);
                btnModeToggle.setText("Edit");
                break;
        }
    }

    /** 學生點擊清單項目 -> 進入作答層 */
    public void onStudentOpenQuiz(long quizId) {
        activeQuizId = quizId;
        switchLayer(ScreenLayer.TAKE);
        // TODO: 從 quiz_questions 動態產生題目卡片與 RadioGroup
    }

    /** 老師點擊清單項目 -> 預設先開統計或編輯（可按右上角切換） */
    public void onTeacherOpenQuiz(long quizId) {
        activeQuizId = quizId;
        openTeacherStats(quizId);
    }

    private void openTeacherStats(long quizId) {
        switchLayer(ScreenLayer.STATS);
        // 範例：替換為真實 SQL 查詢結果
        int onTime = 0, late = 0, missing = 0;
        double avg = 0.0, max = 0.0, min = 0.0;
        tvStatsCounts.setText("On-time: " + onTime + " | Late: " + late + " | Missing: " + missing);
        tvStatsScores.setText(String.format(Locale.US, "Avg: %.1f | Max: %.1f | Min: %.1f", avg, max, min));
    }

    private void submitStudentQuiz() {
        String submittedAt = new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.US).format(new Date());
        // TODO: 比對 deadline_at 決定 on_time / late，計分後寫入 quiz_submissions
        Toast.makeText(this, "Submitted at " + submittedAt, Toast.LENGTH_SHORT).show();
        switchLayer(ScreenLayer.LIST);
        loadQuizList();
    }

    private void saveTeacherQuizConfig() {
        // TODO: 驗證標題、截止時間與題目，UPSERT quizzes 與 quiz_questions
        Toast.makeText(this, "Quiz saved.", Toast.LENGTH_SHORT).show();
        switchLayer(ScreenLayer.LIST);
        loadQuizList();
    }

    private void loadQuizList() {
        // TODO: 查詢 quizzes 並綁定 rvQuizList Adapter
    }

    private void handleBack() {
        if (currentLayer != ScreenLayer.LIST) {
            switchLayer(ScreenLayer.LIST);
        } else {
            finish();
        }
    }

    private void setupBackNavigation() {
        getOnBackPressedDispatcher().addCallback(this, new OnBackPressedCallback(true) {
            @Override
            public void handleOnBackPressed() {
                handleBack();
            }
        });
    }
}
