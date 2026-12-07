package com.example.teambox_alpha;

import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.os.Bundle;
import android.text.TextUtils;
import android.widget.Button;
import android.widget.EditText;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

public class LoginActivity extends AppCompatActivity {

    public static final String PREF_NAME = "teambox_session";
    public static final String KEY_USER_ID = "user_id";
    public static final String KEY_USER_USERNAME = "user_username";
    public static final String KEY_USER_EMAIL = "user_email";
    public static final String KEY_USER_ROLE = "user_role";
    public static final String KEY_USER_AVATAR_URL = "user_avatar_url";
    public static final String KEY_TWO_FA_ENABLED = "two_fa_enabled";

    private EditText etUID;
    private EditText etPasswd;
    private Button btLogin;
    private Button btForget;
    private Button btRegist;

    private TeamBoxMetaDBhelper METAdbHelper;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_login);

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.main), (v, insets) -> {
            Insets systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
            v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom);
            return insets;
        });

        METAdbHelper = new TeamBoxMetaDBhelper(this);
        bindViews();
        setupListeners();
    }

    private void bindViews() {
        etUID = findViewById(R.id.etUID);
        etPasswd = findViewById(R.id.etPasswd);
        btLogin = findViewById(R.id.btLogin);
        btForget = findViewById(R.id.btForget);
        btRegist = findViewById(R.id.btRegist);
    }

    private void setupListeners() {
        btLogin.setOnClickListener(v -> attemptLogin());

        btForget.setOnClickListener(v ->
                Toast.makeText(this, "Please contact your supervisor or admin to reset password.", Toast.LENGTH_SHORT).show()
        );

        btRegist.setOnClickListener(v ->
                Toast.makeText(this, "Registration page is not available yet.", Toast.LENGTH_SHORT).show()
        );
    }

    private void attemptLogin() {
        String uidOrEmail = etUID.getText().toString().trim();
        String password = etPasswd.getText().toString();

        etUID.setError(null);
        etPasswd.setError(null);

        if (TextUtils.isEmpty(uidOrEmail)) {
            etUID.setError("Please enter your user ID or email");
            etUID.requestFocus();
            return;
        }

        if (TextUtils.isEmpty(password)) {
            etPasswd.setError("Please enter your password");
            etPasswd.requestFocus();
            return;
        }

        SQLiteDatabase METAdb = METAdbHelper.getReadableDatabase();
        String sql = "SELECT id, username, email, role, avatar_url, two_fa_enabled FROM users " +
                "WHERE (email = ? COLLATE NOCASE OR username = ? COLLATE NOCASE OR CAST(id AS TEXT) = ?) " +
                "AND password_hash = ? LIMIT 1";

        try (Cursor cursor = METAdb.rawQuery(sql, new String[]{uidOrEmail, uidOrEmail, uidOrEmail, password})) {
            if (cursor.moveToFirst()) {
                int userId = cursor.getInt(cursor.getColumnIndexOrThrow("id"));
                String username = cursor.getString(cursor.getColumnIndexOrThrow("username"));
                String email = cursor.getString(cursor.getColumnIndexOrThrow("email"));
                String role = cursor.getString(cursor.getColumnIndexOrThrow("role"));
                String avatarUrl = cursor.getString(cursor.getColumnIndexOrThrow("avatar_url"));
                int twoFaEnabled = cursor.getInt(cursor.getColumnIndexOrThrow("two_fa_enabled"));

                saveSession(userId, username, email, role, avatarUrl, twoFaEnabled);
                proceedToVerify(userId, username, email, role, avatarUrl, twoFaEnabled);
            } else {
                etPasswd.setError("Invalid credentials");
                Toast.makeText(this, "Login failed. Check your user ID/email and password.", Toast.LENGTH_SHORT).show();
            }
        }
    }

    private void saveSession(int userId, String username, String email, String role, String avatarUrl, int twoFaEnabled) {
        SharedPreferences prefs = getSharedPreferences(PREF_NAME, MODE_PRIVATE);
        prefs.edit()
                .putInt(KEY_USER_ID, userId)
                .putString(KEY_USER_USERNAME, username)
                .putString(KEY_USER_EMAIL, email)
                .putString(KEY_USER_ROLE, role)
                .putString(KEY_USER_AVATAR_URL, avatarUrl)
                .putInt(KEY_TWO_FA_ENABLED, twoFaEnabled)
                .apply();
    }

    private void proceedToVerify(int userId, String username, String email, String role, String avatarUrl, int twoFaEnabled) {
        Intent intent = new Intent(LoginActivity.this, VerifyActivity.class);
        intent.putExtra(KEY_USER_ID, userId);
        intent.putExtra(KEY_USER_USERNAME, username);
        intent.putExtra(KEY_USER_EMAIL, email);
        intent.putExtra(KEY_USER_ROLE, role);
        intent.putExtra(KEY_USER_AVATAR_URL, avatarUrl);
        intent.putExtra(KEY_TWO_FA_ENABLED, twoFaEnabled);
        startActivity(intent);
        finish();
    }
}
