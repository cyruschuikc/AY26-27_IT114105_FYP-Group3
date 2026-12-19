package com.example.teambox_alpha;

import android.content.Intent;
import android.content.SharedPreferences;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.os.Bundle;
import android.text.TextUtils;
import android.view.View;
import android.widget.ImageButton;
import android.widget.TextView;

import androidx.activity.EdgeToEdge;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import com.google.android.material.card.MaterialCardView;

public class UserProfileActivity extends AppCompatActivity {

    private TeamBoxMetaDBhelper dbHelper;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_user_profile);

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.flUserProfileRoot), (v, insets) -> {
            Insets bars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
            v.setPadding(bars.left, bars.top, bars.right, bars.bottom);
            return insets;
        });
        if (getSupportActionBar() != null) getSupportActionBar().hide();

        ImageButton btBack = findViewById(R.id.btBackProfile);
        if (btBack != null) btBack.setOnClickListener(v -> finish());

        SharedPreferences prefs = getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE);
        Intent intent = getIntent();

        int userId = intent.getIntExtra(LoginActivity.KEY_USER_ID, prefs.getInt(LoginActivity.KEY_USER_ID, -1));
        int studentId = intent.getIntExtra(VerifyActivity.EXTRA_STUDENT_ID, prefs.getInt(VerifyActivity.EXTRA_STUDENT_ID, -1));
        int twoFa = intent.getIntExtra(LoginActivity.KEY_TWO_FA_ENABLED, prefs.getInt(LoginActivity.KEY_TWO_FA_ENABLED, 1));
        String username = firstNonEmpty(intent.getStringExtra(LoginActivity.KEY_USER_USERNAME), prefs.getString(LoginActivity.KEY_USER_USERNAME, "User"));
        String email = firstNonEmpty(intent.getStringExtra(LoginActivity.KEY_USER_EMAIL), prefs.getString(LoginActivity.KEY_USER_EMAIL, "-"));
        String role = firstNonEmpty(intent.getStringExtra(LoginActivity.KEY_USER_ROLE), prefs.getString(LoginActivity.KEY_USER_ROLE, "student"));

        ((TextView) findViewById(R.id.tvProfileUsername)).setText(username);
        ((TextView) findViewById(R.id.tvProfileRole)).setText("Role: " + role);
        ((TextView) findViewById(R.id.tvProfileEmail)).setText("Email: " + email);
        ((TextView) findViewById(R.id.tvProfileTwoFa)).setText("2FA: " + (twoFa == 1 ? "Enabled" : "Disabled"));

        TextView tvGender = findViewById(R.id.tvProfileGender);
        MaterialCardView cvStudent = findViewById(R.id.cvStudentDetails);
        MaterialCardView cvTeacher = findViewById(R.id.cvTeacherDetails);

        dbHelper = new TeamBoxMetaDBhelper(this);
        String gender = loadColumnByUserId("users", "gender", "id", userId);
        tvGender.setText("Gender: " + firstNonEmpty(gender, "-"));

        if (isTeacherRole(role)) {
            cvStudent.setVisibility(View.GONE);
            cvTeacher.setVisibility(View.VISIBLE);
            bindTeacherDetails(userId);
        } else {
            cvTeacher.setVisibility(View.GONE);
            cvStudent.setVisibility(View.VISIBLE);
            bindStudentDetails(userId, studentId);
        }
    }

    private void bindStudentDetails(int userId, int studentId) {
        String keyCol = studentId > 0 ? "id" : "user_id";
        int keyVal = studentId > 0 ? studentId : userId;

        String studentNumber = loadColumnByUserId("students", "student_number", keyCol, keyVal);
        String gender = loadColumnByUserId("students", "gender", keyCol, keyVal);
        String school = loadColumnByUserId("students", "school", keyCol, keyVal);
        String programme = loadColumnByUserId("students", "programme", keyCol, keyVal);
        String className = loadColumnByUserId("students", "class_name", keyCol, keyVal);
        String awards = loadColumnByUserId("students", "awards", keyCol, keyVal);
        String achievements = loadColumnByUserId("students", "achievements", keyCol, keyVal);

        if (!TextUtils.isEmpty(gender)) {
            ((TextView) findViewById(R.id.tvProfileGender)).setText("Gender: " + gender);
        }

        String sidText = studentId > 0 ? String.valueOf(studentId) : "-";
        if (!TextUtils.isEmpty(studentNumber)) sidText += " (" + studentNumber + ")";

        ((TextView) findViewById(R.id.tvProfileStudentId)).setText("Student ID: " + sidText);
        ((TextView) findViewById(R.id.tvStuSchool)).setText("School: " + firstNonEmpty(school, "-"));
        ((TextView) findViewById(R.id.tvStuProgramme)).setText("Programme: " + firstNonEmpty(programme, "-"));
        ((TextView) findViewById(R.id.tvStuClass)).setText("Class: " + firstNonEmpty(className, "-"));
        ((TextView) findViewById(R.id.tvStuAwards)).setText(firstNonEmpty(awards, "No awards recorded yet."));
        ((TextView) findViewById(R.id.tvStuAchievements)).setText(firstNonEmpty(achievements, "No achievements recorded yet."));
    }

    private void bindTeacherDetails(int userId) {
        String staffId = loadColumnByUserId("teachers", "staff_id", "user_id", userId);
        String gender = loadColumnByUserId("teachers", "gender", "user_id", userId);
        String college = loadColumnByUserId("teachers", "college", "user_id", userId);
        String title = loadColumnByUserId("teachers", "title", "user_id", userId);
        String office = loadColumnByUserId("teachers", "office", "user_id", userId);
        String achievements = loadColumnByUserId("teachers", "achievements", "user_id", userId);

        if (!TextUtils.isEmpty(gender)) {
            ((TextView) findViewById(R.id.tvProfileGender)).setText("Gender: " + gender);
        }

        ((TextView) findViewById(R.id.tvTeacherStaffId)).setText("Staff ID: " + firstNonEmpty(staffId, "-"));
        ((TextView) findViewById(R.id.tvTeacherCollege)).setText("College / Dept: " + firstNonEmpty(college, "-"));
        ((TextView) findViewById(R.id.tvTeacherTitle)).setText("Title: " + firstNonEmpty(title, "-"));
        ((TextView) findViewById(R.id.tvTeacherOffice)).setText("Office / Contact: " + firstNonEmpty(office, "-"));
        ((TextView) findViewById(R.id.tvTeacherAchievements)).setText(firstNonEmpty(achievements, "No achievements recorded yet."));
    }

    private String loadColumnByUserId(String table, String column, String whereCol, int idVal) {
        if (idVal <= 0 || dbHelper == null) return "";
        SQLiteDatabase db = dbHelper.getReadableDatabase();
        String sql = "SELECT COALESCE(" + column + ", '') FROM " + table + " WHERE " + whereCol + " = ? LIMIT 1";
        try (Cursor c = db.rawQuery(sql, new String[]{String.valueOf(idVal)})) {
            if (c.moveToFirst()) return c.getString(0);
        } catch (Exception ignored) {
        }
        return "";
    }

    private boolean isTeacherRole(String role) {
        if (TextUtils.isEmpty(role)) return false;
        String r = role.trim().toLowerCase();
        return r.contains("teacher") || r.contains("lecturer") || r.contains("staff") || r.contains("supervisor");
    }

    private String firstNonEmpty(String a, String b) {
        return !TextUtils.isEmpty(a) ? a : (!TextUtils.isEmpty(b) ? b : "-");
    }
}
