package com.example.teambox_alpha;

import android.content.Intent;
import android.database.sqlite.SQLiteDatabase;
import android.os.Bundle;
import android.view.View;
import android.widget.Button;

import androidx.activity.EdgeToEdge;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

public class MainActivity extends AppCompatActivity {

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_main);

        View rootView = findViewById(R.id.main);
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

        // 行 MainActivity 時初始化並載入本地 SQLite Meta DB（含 v2 tasks 表與測試資料）
        TeamBoxMetaDBhelper dbHelper = new TeamBoxMetaDBhelper(this);
        SQLiteDatabase db = dbHelper.getWritableDatabase();
        if (db.isOpen()) {
            dbHelper.verifyUserLogin("260222112@stu.vtc.edu.hk", "12345");
        }

        Button btnEnter = findViewById(R.id.button);
        if (btnEnter != null) {
            btnEnter.setOnClickListener(v -> {
                Intent intent = new Intent(MainActivity.this, LoginActivity.class);
                startActivity(intent);
            });
        }
    }
}
