package com.example.teambox_alpha;

import android.os.Bundle;
import android.widget.ImageButton;
import android.widget.RadioButton;
import android.widget.RadioGroup;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import com.google.android.material.button.MaterialButton;

public class MyQuizActivity extends AppCompatActivity {

    private static final String[][] QUESTIONS = {
            {"Which SQLite clause prevents duplicate rows on insert?", "ON CONFLICT IGNORE", "GROUP BY", "ORDER BY", "0"},
            {"Which layout is used as the root container in these screens?", "FrameLayout", "TableLayout", "GridLayout", "0"}
    };

    private int index = 0;
    private int score = 0;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_my_quiz);

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.flMyQuizRoot), (v, insets) -> {
            Insets bars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
            v.setPadding(bars.left, bars.top, bars.right, bars.bottom);
            return insets;
        });
        if (getSupportActionBar() != null) getSupportActionBar().hide();

        ImageButton btBack = findViewById(R.id.btBackQuiz);
        if (btBack != null) btBack.setOnClickListener(v -> finish());

        TextView tvProgress = findViewById(R.id.tvQuizProgress);
        TextView tvQuestion = findViewById(R.id.tvQuizQuestion);
        RadioGroup rgOptions = findViewById(R.id.rgQuizOptions);
        MaterialButton btnSubmit = findViewById(R.id.btnSubmitQuizAnswer);
        TextView tvResult = findViewById(R.id.tvQuizResult);

        bindQuestion(tvProgress, tvQuestion, rgOptions);

        btnSubmit.setOnClickListener(v -> {
            int checkedId = rgOptions.getCheckedRadioButtonId();
            if (checkedId == -1) {
                Toast.makeText(this, "Please choose an option", Toast.LENGTH_SHORT).show();
                return;
            }
            int selectedIdx = rgOptions.indexOfChild(findViewById(checkedId));
            int answerIdx = Integer.parseInt(QUESTIONS[index][4]);
            if (selectedIdx == answerIdx) score++;

            index++;
            if (index < QUESTIONS.length) {
                bindQuestion(tvProgress, tvQuestion, rgOptions);
            } else {
                btnSubmit.setEnabled(false);
                tvResult.setText("Completed! Score: " + score + " / " + QUESTIONS.length);
            }
        });
    }

    private void bindQuestion(TextView tvProgress, TextView tvQuestion, RadioGroup rgOptions) {
        String[] q = QUESTIONS[index];
        tvProgress.setText("Question " + (index + 1) + " / " + QUESTIONS.length);
        tvQuestion.setText(q[0]);
        rgOptions.removeAllViews();
        for (int i = 1; i <= 3; i++) {
            RadioButton rb = new RadioButton(this);
            rb.setText(q[i]);
            rb.setTextSize(14f);
            rgOptions.addView(rb);
        }
    }
}
