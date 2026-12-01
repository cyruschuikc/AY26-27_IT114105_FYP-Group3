package com.example.teambox_alpha;

import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.os.Bundle;
import android.text.Editable;
import android.text.TextUtils;
import android.text.TextWatcher;
import android.view.KeyEvent;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

public class VerifyActivity extends AppCompatActivity {

    public static final String EXTRA_STUDENT_ID = "student_id";
    private static final String TEST_OTP_CODE = "123456";

    private TeamBoxMetaDBhelper METAdbHelper;

    private TextView tv2FA;
    private EditText etDB1, etOtp2, etOtp3, etOtp4, etOtp5, etOtp6;
    private Button btVerify;

    private int pendingUserId = -1;
    private String pendingUsername = "";
    private String pendingEmail = "";
    private String pendingRole = "";
    private int resolvedStudentId = -1;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_verify);

        View rootView = findViewById(android.R.id.content);
        if (rootView != null) {
            ViewCompat.setOnApplyWindowInsetsListener(rootView, (v, insets) -> {
                Insets systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
                v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom);
                return insets;
            });
        }

        METAdbHelper = new TeamBoxMetaDBhelper(this);
        loadIncomingUserData();
        initViews();
        setupOtpInputs();

        if (btVerify != null) {
            btVerify.setOnClickListener(v -> completeVerification());
        }
    }

    private void initViews() {
        tv2FA = findViewById(R.id.tv2FA);
        etDB1 = findViewById(R.id.etDB1);
        etOtp2 = findViewById(R.id.etOtp2);
        etOtp3 = findViewById(R.id.etOtp3);
        etOtp4 = findViewById(R.id.etOtp4);
        etOtp5 = findViewById(R.id.etOtp5);
        etOtp6 = findViewById(R.id.etOtp6);
        btVerify = findViewById(R.id.btVerify);

        if (tv2FA != null) {
            tv2FA.setText("Test Code: " + TEST_OTP_CODE);
        }
    }

    private void setupOtpInputs() {
        EditText[] boxes = {etDB1, etOtp2, etOtp3, etOtp4, etOtp5, etOtp6};
        for (int i = 0; i < boxes.length; i++) {
            final EditText current = boxes[i];
            final EditText next = (i + 1 < boxes.length) ? boxes[i + 1] : null;
            final EditText prev = (i - 1 >= 0) ? boxes[i - 1] : null;

            if (current == null) continue;

            current.addTextChangedListener(new TextWatcher() {
                @Override
                public void beforeTextChanged(CharSequence s, int start, int count, int after) {
                }

                @Override
                public void onTextChanged(CharSequence s, int start, int before, int count) {
                    if (s.length() == 1 && next != null) {
                        next.requestFocus();
                    }
                }

                @Override
                public void afterTextChanged(Editable s) {
                }
            });

            current.setOnKeyListener((v, keyCode, event) -> {
                if (keyCode == KeyEvent.KEYCODE_DEL
                        && event.getAction() == KeyEvent.ACTION_DOWN
                        && current.getText().length() == 0
                        && prev != null) {
                    prev.requestFocus();
                    return true;
                }
                return false;
            });
        }
    }

    private String getEnteredOtp() {
        return safeText(etDB1)
                + safeText(etOtp2)
                + safeText(etOtp3)
                + safeText(etOtp4)
                + safeText(etOtp5)
                + safeText(etOtp6);
    }

    private String safeText(EditText editText) {
        return editText != null ? editText.getText().toString().trim() : "";
    }

    private void loadIncomingUserData() {
        Intent intent = getIntent();
        SharedPreferences prefs = getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE);

        pendingUserId = intent.getIntExtra(
                LoginActivity.KEY_USER_ID,
                prefs.getInt(LoginActivity.KEY_USER_ID, -1)
        );
        pendingUsername = intent.getStringExtra(LoginActivity.KEY_USER_USERNAME);
        if (TextUtils.isEmpty(pendingUsername)) {
            pendingUsername = prefs.getString(LoginActivity.KEY_USER_USERNAME, "");
        }

        pendingEmail = intent.getStringExtra(LoginActivity.KEY_USER_EMAIL);
        if (TextUtils.isEmpty(pendingEmail)) {
            pendingEmail = prefs.getString(LoginActivity.KEY_USER_EMAIL, "");
        }

        pendingRole = intent.getStringExtra(LoginActivity.KEY_USER_ROLE);
        if (TextUtils.isEmpty(pendingRole)) {
            pendingRole = prefs.getString(LoginActivity.KEY_USER_ROLE, "");
        }
    }

    private int resolveStudentId(SQLiteDatabase db, int userId) {
        String sql = "SELECT id FROM students WHERE user_id = ? LIMIT 1";
        try (Cursor cursor = db.rawQuery(sql, new String[]{String.valueOf(userId)})) {
            if (cursor.moveToFirst()) {
                return cursor.getInt(cursor.getColumnIndexOrThrow("id"));
            }
        }
        return -1;
    }

    protected void completeVerification() {
        String enteredOtp = getEnteredOtp();
        if (enteredOtp.length() < 6) {
            Toast.makeText(this, "Please enter all 6 digits", Toast.LENGTH_SHORT).show();
            return;
        }
        if (!TEST_OTP_CODE.equals(enteredOtp)) {
            Toast.makeText(this, "Invalid verify code (use " + TEST_OTP_CODE + ")", Toast.LENGTH_SHORT).show();
            return;
        }

        if (pendingUserId < 0) {
            Toast.makeText(this, "Verification failed: missing user session.", Toast.LENGTH_SHORT).show();
            returnToLogin();
            return;
        }

        SQLiteDatabase METAdb = METAdbHelper.getReadableDatabase();
        String sql = "SELECT id, username, email, role FROM users WHERE id = ? LIMIT 1";
        try (Cursor cursor = METAdb.rawQuery(sql, new String[]{String.valueOf(pendingUserId)})) {
            if (!cursor.moveToFirst()) {
                Toast.makeText(this, "Verification failed: user not found.", Toast.LENGTH_SHORT).show();
                returnToLogin();
                return;
            }
            pendingUsername = cursor.getString(cursor.getColumnIndexOrThrow("username"));
            pendingEmail = cursor.getString(cursor.getColumnIndexOrThrow("email"));
            pendingRole = cursor.getString(cursor.getColumnIndexOrThrow("role"));
        }

        resolvedStudentId = resolveStudentId(METAdb, pendingUserId);

        SharedPreferences prefs = getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE);
        prefs.edit()
                .putInt(LoginActivity.KEY_USER_ID, pendingUserId)
                .putString(LoginActivity.KEY_USER_USERNAME, pendingUsername)
                .putString(LoginActivity.KEY_USER_EMAIL, pendingEmail)
                .putString(LoginActivity.KEY_USER_ROLE, pendingRole)
                .putInt(EXTRA_STUDENT_ID, resolvedStudentId)
                .apply();

        Toast.makeText(this, "Verified: " + pendingUsername + " (" + pendingRole + ")", Toast.LENGTH_SHORT).show();

        Intent nextIntent = new Intent(VerifyActivity.this, StuHomeActivity.class);
        nextIntent.putExtra(LoginActivity.KEY_USER_ID, pendingUserId);
        nextIntent.putExtra(LoginActivity.KEY_USER_USERNAME, pendingUsername);
        nextIntent.putExtra(LoginActivity.KEY_USER_EMAIL, pendingEmail);
        nextIntent.putExtra(LoginActivity.KEY_USER_ROLE, pendingRole);
        nextIntent.putExtra(EXTRA_STUDENT_ID, resolvedStudentId);
        startActivity(nextIntent);
        finish();
    }

    private void returnToLogin() {
        Intent intent = new Intent(VerifyActivity.this, LoginActivity.class);
        startActivity(intent);
        finish();
    }
}
