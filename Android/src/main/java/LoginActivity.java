package com.example.teambox_alpha;

import android.app.AlertDialog;
import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.os.Bundle;
import android.text.InputType;
import android.text.TextUtils;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import java.security.SecureRandom;
import java.util.Locale;

public class LoginActivity extends AppCompatActivity {

    public static final String PREF_NAME = "teambox_session";
    public static final String KEY_USER_ID = "user_id";
    public static final String KEY_USER_USERNAME = "user_username";
    public static final String KEY_USER_EMAIL = "user_email";
    public static final String KEY_USER_ROLE = "user_role";
    public static final String KEY_USER_AVATAR_URL = "user_avatar_url";
    public static final String KEY_TWO_FA_ENABLED = "two_fa_enabled";
    public static final String KEY_IS_ROOT_MODE = "is_root_mode";
    public static final String KEY_ROOT_TARGET_PORTAL = "root_target_portal";

    public static final String EXTRA_IS_ROOT_MODE = "is_root_mode";
    public static final String EXTRA_ROOT_TARGET_PORTAL = "root_target_portal";
    public static final String PORTAL_STUDENT = "student";
    public static final String PORTAL_TEACHER = "teacher";

    private static final String ALPHA_POOL = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz";
    private static final SecureRandom RANDOM = new SecureRandom();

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

        if (getSupportActionBar() != null) {
            getSupportActionBar().hide();
        }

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

                String normalizedRole = role != null ? role.trim().toLowerCase(Locale.ROOT) : "";
                if ("admin".equals(normalizedRole) || "root".equals(normalizedRole)) {
                    showRootConfirmDialog(userId, username, email, role, avatarUrl, twoFaEnabled);
                } else {
                    String defaultPortal = "teacher".equals(normalizedRole) ? PORTAL_TEACHER : PORTAL_STUDENT;
                    saveSession(userId, username, email, role, avatarUrl, twoFaEnabled, false, defaultPortal);
                    proceedToVerify(userId, username, email, role, avatarUrl, twoFaEnabled, false, defaultPortal);
                }
            } else {
                etPasswd.setError("Invalid credentials");
                Toast.makeText(this, "Login failed. Check your user ID/email and password.", Toast.LENGTH_SHORT).show();
            }
        }
    }

    // Dialog 1: 確認是否使用 ROOT 權限
    private void showRootConfirmDialog(int userId, String username, String email, String role,
                                       String avatarUrl, int twoFaEnabled) {
        new AlertDialog.Builder(this)
                .setTitle("Root Privilege Confirmation (1/4)")
                .setMessage("Account [" + username + "] has ROOT permission. Do you confirm using ROOT privilege?")
                .setCancelable(false)
                .setPositiveButton("Confirm Root", (dialog, which) ->
                        showNumeric8CodeDialog(userId, username, email, role, avatarUrl, twoFaEnabled)
                )
                .setNegativeButton("Cancel", (dialog, which) ->
                        handleRootFailureAndReturnHome(
                                userId, username, email,
                                "Layer 1 - Root Privilege Confirmation (1/4)",
                                "User cancelled root privilege confirmation"
                        )
                )
                .show();
    }

    // Dialog 2: 輸入一次性 8 位純數字驗證（一錯即記檔並返回開始頁）
    private void showNumeric8CodeDialog(int userId, String username, String email, String role,
                                        String avatarUrl, int twoFaEnabled) {
        String oneTime8Digits = generateRandomDigits(8);

        LinearLayout container = buildInputDialogView(
                "One-time 8-digit numeric code: " + oneTime8Digits,
                "Enter 8 digits",
                InputType.TYPE_CLASS_NUMBER
        );
        EditText input = container.findViewById(1001);

        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle("Root Numeric Verification (2/4)")
                .setView(container)
                .setCancelable(false)
                .setPositiveButton("Next", null)
                .setNegativeButton("Cancel", (d, which) ->
                        handleRootFailureAndReturnHome(
                                userId, username, email,
                                "Layer 2 - Root 8-Digit Numeric Verification (2/4)",
                                "Root numeric verification cancelled"
                        )
                )
                .create();

        dialog.setOnShowListener(d -> dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String entered = input.getText().toString().trim();
            if (!entered.matches("\\d{8}") || !entered.equals(oneTime8Digits)) {
                dialog.dismiss();
                handleRootFailureAndReturnHome(
                        userId, username, email,
                        "Layer 2 - Root 8-Digit Numeric Verification (2/4)",
                        "8-digit numeric verification mismatch"
                );
                return;
            }
            dialog.dismiss();
            showAlpha10CodeDialog(userId, username, email, role, avatarUrl, twoFaEnabled);
        }));

        dialog.show();
    }

    // Dialog 3: 輸入一次性 10 位大小寫字母二重驗證（一錯即記檔並返回開始頁）
    private void showAlpha10CodeDialog(int userId, String username, String email, String role,
                                       String avatarUrl, int twoFaEnabled) {
        String oneTime10Letters = generateRandomLetters(10);

        LinearLayout container = buildInputDialogView(
                "One-time 10-letter (A-Z / a-z) 2FA code: " + oneTime10Letters,
                "Enter 10 letters (case-sensitive)",
                InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_FLAG_NO_SUGGESTIONS
        );
        EditText input = container.findViewById(1001);

        AlertDialog dialog = new AlertDialog.Builder(this)
                .setTitle("Root 10-Letter 2FA (3/4)")
                .setView(container)
                .setCancelable(false)
                .setPositiveButton("Next", null)
                .setNegativeButton("Cancel", (d, which) ->
                        handleRootFailureAndReturnHome(
                                userId, username, email,
                                "Layer 3 - Root 10-Letter 2FA Verification (3/4)",
                                "Root 10-letter 2FA cancelled"
                        )
                )
                .create();

        dialog.setOnShowListener(d -> dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener(v -> {
            String entered = input.getText().toString().trim();
            if (!entered.matches("[A-Za-z]{10}") || !entered.equals(oneTime10Letters)) {
                dialog.dismiss();
                handleRootFailureAndReturnHome(
                        userId, username, email,
                        "Layer 3 - Root 10-Letter 2FA Verification (3/4)",
                        "10-letter 2FA verification mismatch"
                );
                return;
            }
            dialog.dismiss();
            showRootPortalChoiceDialog(userId, username, email, role, avatarUrl, twoFaEnabled);
        }));

        dialog.show();
    }

    // Dialog 4: 選擇以 Root 權限進入 Student 端或 Teacher 端
    private void showRootPortalChoiceDialog(int userId, String username, String email, String role,
                                            String avatarUrl, int twoFaEnabled) {
        String[] choices = {"Student Portal (StuHomeActivity)", "Teacher Portal (TeacherHomeActivity)"};
        final int[] selectedIndex = {0};

        new AlertDialog.Builder(this)
                .setTitle("Select Root Portal (4/4)")
                .setCancelable(false)
                .setSingleChoiceItems(choices, 0, (dialog, which) -> selectedIndex[0] = which)
                .setPositiveButton("Continue to Verify", (dialog, which) -> {
                    String chosenPortal = selectedIndex[0] == 1 ? PORTAL_TEACHER : PORTAL_STUDENT;
                    saveSession(userId, username, email, role, avatarUrl, twoFaEnabled, true, chosenPortal);
                    proceedToVerify(userId, username, email, role, avatarUrl, twoFaEnabled, true, chosenPortal);
                })
                .setNegativeButton("Cancel", (dialog, which) ->
                        handleRootFailureAndReturnHome(
                                userId, username, email,
                                "Layer 4 - Root Portal Selection (4/4)",
                                "Root portal selection cancelled"
                        )
                )
                .show();
    }

    private void handleRootFailureAndReturnHome(int userId, String username, String email,
                                                String detectionLayer, String reason) {
        RootSecurityAuditVault.recordAnomaly(
                this,
                userId,
                username,
                email,
                detectionLayer,
                reason
        );
        Toast.makeText(
                this,
                "Root verification failed at [" + detectionLayer + "]. Returning to start screen.",
                Toast.LENGTH_LONG
        ).show();

        Intent intent = new Intent(LoginActivity.this, MainActivity.class);
        intent.addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP);
        startActivity(intent);
        finish();
    }

    private LinearLayout buildInputDialogView(String promptText, String hint, int inputType) {
        int pad = (int) (16 * getResources().getDisplayMetrics().density);
        LinearLayout layout = new LinearLayout(this);
        layout.setOrientation(LinearLayout.VERTICAL);
        layout.setPadding(pad, pad, pad, pad);

        TextView tvHint = new TextView(this);
        tvHint.setText(promptText);
        tvHint.setTextIsSelectable(true);
        tvHint.setPadding(0, 0, 0, pad / 2);

        EditText etInput = new EditText(this);
        etInput.setId(1001);
        etInput.setHint(hint);
        etInput.setInputType(inputType);
        etInput.setSingleLine(true);

        layout.addView(tvHint);
        layout.addView(etInput);
        return layout;
    }

    private String generateRandomDigits(int length) {
        StringBuilder sb = new StringBuilder(length);
        for (int i = 0; i < length; i++) {
            sb.append(RANDOM.nextInt(10));
        }
        return sb.toString();
    }

    private String generateRandomLetters(int length) {
        StringBuilder sb = new StringBuilder(length);
        for (int i = 0; i < length; i++) {
            sb.append(ALPHA_POOL.charAt(RANDOM.nextInt(ALPHA_POOL.length())));
        }
        return sb.toString();
    }

    private void saveSession(int userId, String username, String email, String role,
                             String avatarUrl, int twoFaEnabled, boolean isRootMode, String rootTargetPortal) {
        SharedPreferences prefs = getSharedPreferences(PREF_NAME, MODE_PRIVATE);
        prefs.edit()
                .putInt(KEY_USER_ID, userId)
                .putString(KEY_USER_USERNAME, username)
                .putString(KEY_USER_EMAIL, email)
                .putString(KEY_USER_ROLE, role)
                .putString(KEY_USER_AVATAR_URL, avatarUrl)
                .putInt(KEY_TWO_FA_ENABLED, twoFaEnabled)
                .putBoolean(KEY_IS_ROOT_MODE, isRootMode)
                .putString(KEY_ROOT_TARGET_PORTAL, rootTargetPortal)
                .apply();
    }

    private void proceedToVerify(int userId, String username, String email, String role,
                                 String avatarUrl, int twoFaEnabled, boolean isRootMode, String rootTargetPortal) {
        Intent intent = new Intent(LoginActivity.this, VerifyActivity.class);
        intent.putExtra(KEY_USER_ID, userId);
        intent.putExtra(KEY_USER_USERNAME, username);
        intent.putExtra(KEY_USER_EMAIL, email);
        intent.putExtra(KEY_USER_ROLE, role);
        intent.putExtra(KEY_USER_AVATAR_URL, avatarUrl);
        intent.putExtra(KEY_TWO_FA_ENABLED, twoFaEnabled);
        intent.putExtra(EXTRA_IS_ROOT_MODE, isRootMode);
        intent.putExtra(EXTRA_ROOT_TARGET_PORTAL, rootTargetPortal);
        startActivity(intent);
        finish();
    }
}
