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
import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import java.security.SecureRandom;
import java.util.Locale;

public class VerifyActivity extends AppCompatActivity {

    public static final String EXTRA_STUDENT_ID = "student_id";
    public static final String EXTRA_TEACHER_ID = "teacher_id";
    private static final SecureRandom SECURE_RANDOM = new SecureRandom();

    private TeamBoxMetaDBhelper METAdbHelper;

    private TextView tv2FA;
    private EditText etDB1, etOtp2, etOtp3, etOtp4, etOtp5, etOtp6;
    private Button btVerify;

    private String currentOtpCode = "";
    private int pendingUserId = -1;
    private String pendingUsername = "";
    private String pendingEmail = "";
    private String pendingRole = "";
    private String pendingAvatarUrl = "";
    private int pendingTwoFaEnabled = 1;
    private boolean isRootMode = false;
    private String rootTargetPortal = LoginActivity.PORTAL_STUDENT;
    private int resolvedStudentId = -1;
    private int resolvedTeacherId = -1;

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

        if (getSupportActionBar() != null) {
            getSupportActionBar().hide();
        }

        METAdbHelper = new TeamBoxMetaDBhelper(this);
        initViews();
        setupOtpInputs();
        refreshSessionAndGenerateOtp(getIntent());

        if (btVerify != null) {
            btVerify.setOnClickListener(v -> completeVerification(false));
        }
    }

    @Override
    protected void onNewIntent(@NonNull Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        refreshSessionAndGenerateOtp(intent);
    }

    private void refreshSessionAndGenerateOtp(Intent intent) {
        loadIncomingUserData(intent);
        if (pendingUserId >= 0 && pendingTwoFaEnabled == 0 && !isRootMode) {
            completeVerification(true);
            return;
        }
        clearOtpInputs();
        generateNewOtpCode(null);
    }

    private void generateNewOtpCode(String previousCode) {
        String nextCode;
        do {
            int code = SECURE_RANDOM.nextInt(1_000_000);
            nextCode = String.format(Locale.US, "%06d", code);
        } while (nextCode.equals(previousCode));

        currentOtpCode = nextCode;
        if (tv2FA != null) {
            tv2FA.setText("Verify Code: " + currentOtpCode);
        }
    }

    private void clearOtpInputs() {
        EditText[] boxes = {etDB1, etOtp2, etOtp3, etOtp4, etOtp5, etOtp6};
        for (EditText box : boxes) {
            if (box != null) {
                box.setText("");
            }
        }
        if (etDB1 != null) {
            etDB1.requestFocus();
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

    private void loadIncomingUserData(Intent intent) {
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

        pendingAvatarUrl = intent.getStringExtra(LoginActivity.KEY_USER_AVATAR_URL);
        if (TextUtils.isEmpty(pendingAvatarUrl)) {
            pendingAvatarUrl = prefs.getString(LoginActivity.KEY_USER_AVATAR_URL, "");
        }

        pendingTwoFaEnabled = intent.getIntExtra(
                LoginActivity.KEY_TWO_FA_ENABLED,
                prefs.getInt(LoginActivity.KEY_TWO_FA_ENABLED, 1)
        );

        isRootMode = intent.getBooleanExtra(
                LoginActivity.EXTRA_IS_ROOT_MODE,
                prefs.getBoolean(LoginActivity.KEY_IS_ROOT_MODE, false)
        );

        String extraPortal = intent.getStringExtra(LoginActivity.EXTRA_ROOT_TARGET_PORTAL);
        if (!TextUtils.isEmpty(extraPortal)) {
            rootTargetPortal = extraPortal;
        } else {
            rootTargetPortal = prefs.getString(LoginActivity.KEY_ROOT_TARGET_PORTAL, LoginActivity.PORTAL_STUDENT);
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

    private int resolveTeacherId(SQLiteDatabase db, int userId) {
        String sql = "SELECT id FROM teachers WHERE user_id = ? LIMIT 1";
        try (Cursor cursor = db.rawQuery(sql, new String[]{String.valueOf(userId)})) {
            if (cursor.moveToFirst()) {
                return cursor.getInt(cursor.getColumnIndexOrThrow("id"));
            }
        }
        return -1;
    }

    protected void completeVerification() {
        completeVerification(false);
    }

    protected void completeVerification(boolean bypassOtp) {
        if (!bypassOtp && (pendingTwoFaEnabled != 0 || isRootMode)) {
            String enteredOtp = getEnteredOtp();
            if (enteredOtp.length() < 6) {
                Toast.makeText(this, "Please enter all 6 digits", Toast.LENGTH_SHORT).show();
                return;
            }
            if (!currentOtpCode.equals(enteredOtp)) {
                String previousCode = currentOtpCode;
                clearOtpInputs();
                generateNewOtpCode(previousCode);
                Toast.makeText(
                        this,
                        "Invalid verify code. A new code has been generated.",
                        Toast.LENGTH_SHORT
                ).show();
                return;
            }
        }

        if (pendingUserId < 0) {
            Toast.makeText(this, "Verification failed: missing user session.", Toast.LENGTH_SHORT).show();
            returnToLogin();
            return;
        }

        SQLiteDatabase METAdb = METAdbHelper.getReadableDatabase();
        String sql = "SELECT id, username, email, role, avatar_url, two_fa_enabled FROM users WHERE id = ? LIMIT 1";
        try (Cursor cursor = METAdb.rawQuery(sql, new String[]{String.valueOf(pendingUserId)})) {
            if (!cursor.moveToFirst()) {
                Toast.makeText(this, "Verification failed: user not found.", Toast.LENGTH_SHORT).show();
                returnToLogin();
                return;
            }
            pendingUsername = cursor.getString(cursor.getColumnIndexOrThrow("username"));
            pendingEmail = cursor.getString(cursor.getColumnIndexOrThrow("email"));
            pendingRole = cursor.getString(cursor.getColumnIndexOrThrow("role"));
            pendingAvatarUrl = cursor.getString(cursor.getColumnIndexOrThrow("avatar_url"));
            pendingTwoFaEnabled = cursor.getInt(cursor.getColumnIndexOrThrow("two_fa_enabled"));
        }

        resolvedStudentId = resolveStudentId(METAdb, pendingUserId);
        resolvedTeacherId = resolveTeacherId(METAdb, pendingUserId);

        String normalizedRole = pendingRole != null ? pendingRole.trim().toLowerCase(Locale.ROOT) : "";
        Class<?> destinationActivity;
        if ("admin".equals(normalizedRole) || "root".equals(normalizedRole) || isRootMode) {
            isRootMode = true;
            destinationActivity = LoginActivity.PORTAL_TEACHER.equalsIgnoreCase(rootTargetPortal)
                    ? TeacherHomeActivity.class
                    : StuHomeActivity.class;
        } else if ("teacher".equals(normalizedRole)) {
            destinationActivity = TeacherHomeActivity.class;
        } else {
            destinationActivity = StuHomeActivity.class;
        }

        SharedPreferences prefs = getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE);
        prefs.edit()
                .putInt(LoginActivity.KEY_USER_ID, pendingUserId)
                .putString(LoginActivity.KEY_USER_USERNAME, pendingUsername)
                .putString(LoginActivity.KEY_USER_EMAIL, pendingEmail)
                .putString(LoginActivity.KEY_USER_ROLE, pendingRole)
                .putString(LoginActivity.KEY_USER_AVATAR_URL, pendingAvatarUrl)
                .putInt(LoginActivity.KEY_TWO_FA_ENABLED, pendingTwoFaEnabled)
                .putBoolean(LoginActivity.KEY_IS_ROOT_MODE, isRootMode)
                .putString(LoginActivity.KEY_ROOT_TARGET_PORTAL, rootTargetPortal)
                .putInt(EXTRA_STUDENT_ID, resolvedStudentId)
                .putInt(EXTRA_TEACHER_ID, resolvedTeacherId)
                .apply();

        Toast.makeText(
                this,
                "Verified: " + pendingUsername + (isRootMode ? " [ROOT -> " + rootTargetPortal + "]" : " (" + pendingRole + ")"),
                Toast.LENGTH_SHORT
        ).show();

        Intent nextIntent = new Intent(VerifyActivity.this, destinationActivity);
        nextIntent.putExtra(LoginActivity.KEY_USER_ID, pendingUserId);
        nextIntent.putExtra(LoginActivity.KEY_USER_USERNAME, pendingUsername);
        nextIntent.putExtra(LoginActivity.KEY_USER_EMAIL, pendingEmail);
        nextIntent.putExtra(LoginActivity.KEY_USER_ROLE, pendingRole);
        nextIntent.putExtra(LoginActivity.KEY_USER_AVATAR_URL, pendingAvatarUrl);
        nextIntent.putExtra(LoginActivity.KEY_TWO_FA_ENABLED, pendingTwoFaEnabled);
        nextIntent.putExtra(LoginActivity.EXTRA_IS_ROOT_MODE, isRootMode);
        nextIntent.putExtra(LoginActivity.EXTRA_ROOT_TARGET_PORTAL, rootTargetPortal);
        nextIntent.putExtra(EXTRA_STUDENT_ID, resolvedStudentId);
        nextIntent.putExtra(EXTRA_TEACHER_ID, resolvedTeacherId);
        startActivity(nextIntent);
        finish();
    }

    private void returnToLogin() {
        Intent intent = new Intent(VerifyActivity.this, LoginActivity.class);
        startActivity(intent);
        finish();
    }
}
