package com.example.teambox_alpha;

import android.content.ContentValues;
import android.content.Intent;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.os.Bundle;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.ImageButton;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import java.util.ArrayList;
import java.util.List;

public class NotificationActivity extends AppCompatActivity {

    private TeamBoxMetaDBhelper dbHelper;
    private int currentUserId = -1;
    private int projectId = -1;

    private RecyclerView rvNotifications;
    private TextView tvEmptyNotifications;
    private TextView tvNotificationTitle;

    private final List<NotificationItem> items = new ArrayList<>();
    private NotificationAdapter adapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_notification);

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.flNotificationRoot), (v, insets) -> {
            Insets bars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
            v.setPadding(bars.left, bars.top, bars.right, bars.bottom);
            return insets;
        });
        if (getSupportActionBar() != null) getSupportActionBar().hide();

        dbHelper = new TeamBoxMetaDBhelper(this);
        projectId = getIntent().getIntExtra("project_id", -1);
        currentUserId = getIntent().getIntExtra("user_id", -1);
        if (currentUserId < 0) {
            currentUserId = getSharedPreferences(LoginActivity.PREF_NAME, MODE_PRIVATE)
                    .getInt(LoginActivity.KEY_USER_ID, 7);
        }

        initViews();
        loadNotifications();
    }

    private void initViews() {
        ImageButton btBack = findViewById(R.id.btBackNotification);
        if (btBack != null) btBack.setOnClickListener(v -> finish());

        tvNotificationTitle = findViewById(R.id.tvNotificationTitle);
        tvEmptyNotifications = findViewById(R.id.tvEmptyNotifications);

        ImageButton btMarkAllRead = findViewById(R.id.btMarkAllRead);
        if (btMarkAllRead != null) {
            btMarkAllRead.setOnClickListener(v -> markAllAsRead());
        }

        adapter = new NotificationAdapter(items, new NotificationAdapter.Listener() {
            @Override
            public void onClick(NotificationItem item) {
                dbHelper.markNotificationAsRead(item.id);
                item.isRead = true;
                adapter.notifyDataSetChanged();
                updateTitleBadge();
                openTarget(item);
            }

            @Override
            public void onLongClick(NotificationItem item) {
                new AlertDialog.Builder(NotificationActivity.this)
                        .setTitle("刪除通知")
                        .setMessage("確定要刪除「" + item.title + "」？")
                        .setPositiveButton("刪除", (d, w) -> {
                            SQLiteDatabase db = dbHelper.getWritableDatabase();
                            db.delete("notifications", "id = ?", new String[]{String.valueOf(item.id)});
                            loadNotifications();
                            Toast.makeText(NotificationActivity.this, "已刪除通知", Toast.LENGTH_SHORT).show();
                        })
                        .setNegativeButton("取消", null)
                        .show();
            }
        });

        rvNotifications = findViewById(R.id.rvNotifications);
        if (rvNotifications != null) {
            rvNotifications.setLayoutManager(new LinearLayoutManager(this));
            rvNotifications.setAdapter(adapter);
        }
    }

    private void loadNotifications() {
        items.clear();
        SQLiteDatabase db = dbHelper.getReadableDatabase();
        String sql = "SELECT id, title, body, COALESCE(target_type,'system'), COALESCE(target_id,-1), is_read, COALESCE(created_at,'') " +
                "FROM notifications WHERE user_id = ? ORDER BY id DESC";

        try (Cursor c = db.rawQuery(sql, new String[]{String.valueOf(currentUserId)})) {
            while (c.moveToNext()) {
                items.add(new NotificationItem(
                        c.getInt(0),
                        c.getString(1),
                        c.getString(2),
                        c.getString(3),
                        c.getInt(4),
                        c.getInt(5) == 1,
                        c.getString(6)
                ));
            }
        } catch (Exception ignored) {
        }

        adapter.notifyDataSetChanged();
        updateTitleBadge();
        if (tvEmptyNotifications != null) {
            tvEmptyNotifications.setVisibility(items.isEmpty() ? View.VISIBLE : View.GONE);
        }
    }

    private void markAllAsRead() {
        SQLiteDatabase db = dbHelper.getWritableDatabase();
        ContentValues values = new ContentValues();
        values.put("is_read", 1);
        db.update("notifications", values, "user_id = ? AND is_read = 0",
                new String[]{String.valueOf(currentUserId)});
        loadNotifications();
        Toast.makeText(this, "已全部標示為已讀", Toast.LENGTH_SHORT).show();
    }

    private void updateTitleBadge() {
        int unread = 0;
        for (NotificationItem item : items) {
            if (!item.isRead) unread++;
        }
        if (tvNotificationTitle != null) {
            tvNotificationTitle.setText(unread > 0 ? "Notifications (" + unread + ")" : "Notifications");
        }
    }

    private void openTarget(NotificationItem item) {
        Intent intent = null;
        switch (item.targetType) {
            case "task":
                intent = new Intent(this, StuTasksActivity.class);
                break;
            case "chat":
            case "group":
                intent = new Intent(this, GroupChactActivity.class);
                if (item.targetId > 0) intent.putExtra("group_id", item.targetId);
                break;
            case "file":
                intent = new Intent(this, StuFilesActivity.class);
                break;
            default:
                return;
        }
        if (projectId > 0) intent.putExtra("project_id", projectId);
        try {
            startActivity(intent);
        } catch (Exception ignored) {
        }
    }

    private static class NotificationItem {
        final int id;
        final String title;
        final String body;
        final String targetType;
        final int targetId;
        boolean isRead;
        final String createdAt;

        NotificationItem(int id, String title, String body, String targetType,
                         int targetId, boolean isRead, String createdAt) {
            this.id = id;
            this.title = title;
            this.body = body;
            this.targetType = targetType;
            this.targetId = targetId;
            this.isRead = isRead;
            this.createdAt = createdAt;
        }
    }

    private static class NotificationAdapter extends RecyclerView.Adapter<NotificationAdapter.VH> {
        interface Listener {
            void onClick(NotificationItem item);
            void onLongClick(NotificationItem item);
        }

        private final List<NotificationItem> data;
        private final Listener listener;

        NotificationAdapter(List<NotificationItem> data, Listener listener) {
            this.data = data;
            this.listener = listener;
        }

        @NonNull
        @Override
        public VH onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            float density = parent.getResources().getDisplayMetrics().density;
            LinearLayout card = new LinearLayout(parent.getContext());
            card.setOrientation(LinearLayout.HORIZONTAL);
            card.setPadding(dp(density, 14), dp(density, 12), dp(density, 14), dp(density, 12));
            RecyclerView.LayoutParams lp = new RecyclerView.LayoutParams(
                    ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
            lp.bottomMargin = dp(density, 10);
            card.setLayoutParams(lp);

            View stripe = new View(parent.getContext());
            LinearLayout.LayoutParams stripeLp = new LinearLayout.LayoutParams(dp(density, 4), ViewGroup.LayoutParams.MATCH_PARENT);
            stripeLp.rightMargin = dp(density, 12);
            card.addView(stripe, stripeLp);

            LinearLayout bodyCol = new LinearLayout(parent.getContext());
            bodyCol.setOrientation(LinearLayout.VERTICAL);
            bodyCol.setLayoutParams(new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f));

            LinearLayout topRow = new LinearLayout(parent.getContext());
            topRow.setOrientation(LinearLayout.HORIZONTAL);
            topRow.setGravity(Gravity.CENTER_VERTICAL);

            TextView tvTag = new TextView(parent.getContext());
            tvTag.setTextSize(10.5f);
            tvTag.setTypeface(null, Typeface.BOLD);
            tvTag.setTextColor(Color.WHITE);
            tvTag.setPadding(dp(density, 8), dp(density, 2), dp(density, 8), dp(density, 2));
            topRow.addView(tvTag);

            TextView tvUnread = new TextView(parent.getContext());
            tvUnread.setText("NEW");
            tvUnread.setTextSize(10f);
            tvUnread.setTypeface(null, Typeface.BOLD);
            tvUnread.setTextColor(Color.parseColor("#DC2626"));
            LinearLayout.LayoutParams unreadLp = new LinearLayout.LayoutParams(
                    ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
            unreadLp.leftMargin = dp(density, 8);
            topRow.addView(tvUnread, unreadLp);

            TextView tvTime = new TextView(parent.getContext());
            tvTime.setTextSize(11f);
            tvTime.setTextColor(Color.parseColor("#64748B"));
            tvTime.setGravity(Gravity.END);
            LinearLayout.LayoutParams timeLp = new LinearLayout.LayoutParams(
                    0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f);
            topRow.addView(tvTime, timeLp);

            bodyCol.addView(topRow);

            TextView tvTitle = new TextView(parent.getContext());
            tvTitle.setTextSize(15f);
            tvTitle.setTypeface(null, Typeface.BOLD);
            tvTitle.setTextColor(Color.parseColor("#0F172A"));
            tvTitle.setPadding(0, dp(density, 6), 0, dp(density, 2));
            bodyCol.addView(tvTitle);

            TextView tvBody = new TextView(parent.getContext());
            tvBody.setTextSize(13f);
            tvBody.setTextColor(Color.parseColor("#475569"));
            bodyCol.addView(tvBody);

            card.addView(bodyCol);
            return new VH(card, stripe, tvTag, tvUnread, tvTime, tvTitle, tvBody);
        }

        @Override
        public void onBindViewHolder(@NonNull VH holder, int position) {
            NotificationItem item = data.get(position);
            int color = typeColor(item.targetType);

            GradientDrawable cardBg = new GradientDrawable();
            cardBg.setCornerRadius(24f);
            cardBg.setColor(item.isRead ? Color.WHITE : Color.parseColor("#EEF5FC"));
            holder.itemView.setBackground(cardBg);

            holder.stripe.setBackgroundColor(item.isRead ? Color.parseColor("#CBD5E1") : color);

            GradientDrawable tagBg = new GradientDrawable();
            tagBg.setCornerRadius(16f);
            tagBg.setColor(color);
            holder.tvTag.setBackground(tagBg);
            holder.tvTag.setText(item.targetType.toUpperCase());

            holder.tvUnread.setVisibility(item.isRead ? View.GONE : View.VISIBLE);
            holder.tvTime.setText(item.createdAt);
            holder.tvTitle.setText(item.title);
            holder.tvBody.setText(item.body);

            holder.itemView.setOnClickListener(v -> listener.onClick(item));
            holder.itemView.setOnLongClickListener(v -> {
                listener.onLongClick(item);
                return true;
            });
        }

        @Override
        public int getItemCount() {
            return data.size();
        }

        private int typeColor(String type) {
            switch (type) {
                case "task": return Color.parseColor("#0284C7");
                case "file": return Color.parseColor("#D97706");
                case "group":
                case "chat": return Color.parseColor("#0D9488");
                default: return Color.parseColor("#004C99");
            }
        }

        private int dp(float density, int value) {
            return Math.round(value * density);
        }

        static class VH extends RecyclerView.ViewHolder {
            final View stripe;
            final TextView tvTag;
            final TextView tvUnread;
            final TextView tvTime;
            final TextView tvTitle;
            final TextView tvBody;

            VH(View itemView, View stripe, TextView tvTag, TextView tvUnread,
               TextView tvTime, TextView tvTitle, TextView tvBody) {
                super(itemView);
                this.stripe = stripe;
                this.tvTag = tvTag;
                this.tvUnread = tvUnread;
                this.tvTime = tvTime;
                this.tvTitle = tvTitle;
                this.tvBody = tvBody;
            }
        }
    }
}
