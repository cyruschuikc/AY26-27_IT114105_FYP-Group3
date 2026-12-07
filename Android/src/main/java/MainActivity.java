package com.example.teambox_alpha;

import android.content.Intent;
import android.database.sqlite.SQLiteDatabase;
import android.os.Bundle;
import android.util.Log;
import android.view.View;
import android.widget.Button;

import androidx.activity.EdgeToEdge;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

public class MainActivity extends AppCompatActivity {

    private static final String TAG = "TeamBoxMainActivity";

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

        // Initialize and upgrade local SQLite Meta DB (v6 schema + expanded seed data)
        initMetaDatabase();

        Button btnEnter = findViewById(R.id.button);
        if (btnEnter != null) {
            btnEnter.setOnClickListener(v -> {
                Intent intent = new Intent(MainActivity.this, LoginActivity.class);
                startActivity(intent);
            });
        }
    }

    private void initMetaDatabase() {
        TeamBoxMetaDBhelper dbHelper = new TeamBoxMetaDBhelper(this);
        SQLiteDatabase db = dbHelper.getWritableDatabase();
        if (db.isOpen()) {
            boolean seedReady = dbHelper.verifyUserLogin("260222112@stu.vtc.edu.hk", "12345");
            int unreadCount = dbHelper.getUnreadNotificationCount(7);
            Log.d(TAG, "Meta DB v" + TeamBoxMetaDBhelper.DATABASE_VERSION
                    + " ready=" + seedReady
                    + ", user7_unread_notifications=" + unreadCount);
        }
    }
}
