package com.example.teambox_alpha;

import android.app.DatePickerDialog;
import android.app.TimePickerDialog;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.os.Bundle;
import android.text.TextUtils;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.ArrayAdapter;
import android.widget.EditText;
import android.widget.ImageButton;
import android.widget.LinearLayout;
import android.widget.Spinner;
import android.widget.TextView;
import android.widget.Toast;

import androidx.activity.EdgeToEdge;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AlertDialog;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.recyclerview.widget.GridLayoutManager;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import com.google.android.material.floatingactionbutton.FloatingActionButton;

import java.time.LocalDate;
import java.time.YearMonth;
import java.time.format.TextStyle;
import java.util.ArrayList;
import java.util.Comparator;
import java.util.HashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;

public class CalendarActivity extends AppCompatActivity {

    private TeamBoxMetaDBhelper dbHelper;
    private int projectId = -1;

    private YearMonth currentMonth;
    private LocalDate selectedDate;

    private TextView tvMonthTitle;
    private TextView tvSelectedDate;
    private TextView tvEventCountBadge;
    private TextView tvCalendarEvents;
    private View cvCalendarEmpty;
    private RecyclerView rvCalendarDays;
    private RecyclerView rvDayEvents;

    private final Map<LocalDate, List<CalendarItem>> eventsByDate = new HashMap<>();
    private final List<DayCell> dayCells = new ArrayList<>();
    private final List<CalendarItem> selectedDayItems = new ArrayList<>();

    private DayGridAdapter dayGridAdapter;
    private EventTimelineAdapter eventAdapter;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_calendar);

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.flCalendarRoot), (v, insets) -> {
            Insets bars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
            v.setPadding(bars.left, bars.top, bars.right, bars.bottom);
            return insets;
        });
        if (getSupportActionBar() != null) getSupportActionBar().hide();

        dbHelper = new TeamBoxMetaDBhelper(this);
        projectId = getIntent().getIntExtra("project_id", -1);

        LocalDate today = LocalDate.now();
        selectedDate = today;
        currentMonth = YearMonth.from(today);

        initViews();
        refreshAll();
    }

    private void refreshAll() {
        reloadMonthEvents();
        renderMonthGrid();
        renderSelectedDateEvents();
    }

    private void initViews() {
        ImageButton btBack = findViewById(R.id.btBackCalendar);
        if (btBack != null) btBack.setOnClickListener(v -> finish());

        ImageButton btToday = findViewById(R.id.btTodayCalendar);
        if (btToday != null) {
            btToday.setOnClickListener(v -> {
                LocalDate today = LocalDate.now();
                selectedDate = today;
                currentMonth = YearMonth.from(today);
                refreshAll();
            });
        }

        ImageButton btPrev = findViewById(R.id.btPrevMonth);
        if (btPrev != null) {
            btPrev.setOnClickListener(v -> {
                currentMonth = currentMonth.minusMonths(1);
                reloadMonthEvents();
                renderMonthGrid();
            });
        }

        ImageButton btNext = findViewById(R.id.btNextMonth);
        if (btNext != null) {
            btNext.setOnClickListener(v -> {
                currentMonth = currentMonth.plusMonths(1);
                reloadMonthEvents();
                renderMonthGrid();
            });
        }

        FloatingActionButton fabAdd = findViewById(R.id.fabAddEvent);
        if (fabAdd != null) {
            fabAdd.setOnClickListener(v -> showAddEventDialog());
        }

        tvMonthTitle = findViewById(R.id.tvMonthTitle);
        tvSelectedDate = findViewById(R.id.tvSelectedDate);
        tvEventCountBadge = findViewById(R.id.tvEventCountBadge);
        tvCalendarEvents = findViewById(R.id.tvCalendarEvents);
        cvCalendarEmpty = findViewById(R.id.cvCalendarEmpty);

        rvCalendarDays = findViewById(R.id.rvCalendarDays);
        rvCalendarDays.setLayoutManager(new GridLayoutManager(this, 7));
        dayGridAdapter = new DayGridAdapter(dayCells, date -> {
            selectedDate = date;
            dayGridAdapter.notifyDataSetChanged();
            renderSelectedDateEvents();
        });
        rvCalendarDays.setAdapter(dayGridAdapter);

        rvDayEvents = findViewById(R.id.rvDayEvents);
        rvDayEvents.setLayoutManager(new LinearLayoutManager(this));
        eventAdapter = new EventTimelineAdapter(selectedDayItems, item -> {
            if (!item.isUserEvent) return;
            new AlertDialog.Builder(this)
                    .setTitle("刪除事件")
                    .setMessage("確定要刪除「" + item.title + "」？")
                    .setPositiveButton("刪除", (d, w) -> {
                        dbHelper.deleteCalendarEvent(item.id);
                        refreshAll();
                    })
                    .setNegativeButton("取消", null)
                    .show();
        });
        rvDayEvents.setAdapter(eventAdapter);
    }

    private void showAddEventDialog() {
        int pad = Math.round(16 * getResources().getDisplayMetrics().density);
        LinearLayout container = new LinearLayout(this);
        container.setOrientation(LinearLayout.VERTICAL);
        container.setPadding(pad, pad, pad, 0);

        EditText etTitle = new EditText(this);
        etTitle.setHint("事件標題（必填）");
        container.addView(etTitle);

        Spinner spCategory = new Spinner(this);
        String[] categories = {"Event", "Task", "Exam", "Milestone"};
        spCategory.setAdapter(new ArrayAdapter<>(this, android.R.layout.simple_spinner_dropdown_item, categories));
        container.addView(spCategory);

        EditText etDate = new EditText(this);
        etDate.setText(selectedDate.toString());
        etDate.setFocusable(false);
        etDate.setOnClickListener(v -> new DatePickerDialog(
                this,
                (view, y, m, d) -> etDate.setText(String.format(Locale.getDefault(), "%04d-%02d-%02d", y, m + 1, d)),
                selectedDate.getYear(),
                selectedDate.getMonthValue() - 1,
                selectedDate.getDayOfMonth()
        ).show());
        container.addView(etDate);

        EditText etTime = new EditText(this);
        etTime.setText("09:00");
        etTime.setFocusable(false);
        etTime.setOnClickListener(v -> new TimePickerDialog(
                this,
                (view, h, min) -> etTime.setText(String.format(Locale.getDefault(), "%02d:%02d", h, min)),
                9, 0, true
        ).show());
        container.addView(etTime);

        EditText etDuration = new EditText(this);
        etDuration.setHint("持續分鐘（預設 60）");
        etDuration.setInputType(android.text.InputType.TYPE_CLASS_NUMBER);
        etDuration.setText("60");
        container.addView(etDuration);

        EditText etNotes = new EditText(this);
        etNotes.setHint("備註／地點（選填）");
        container.addView(etNotes);

        new AlertDialog.Builder(this)
                .setTitle("新增個人事件")
                .setView(container)
                .setPositiveButton("儲存", (dialog, which) -> {
                    String title = etTitle.getText().toString().trim();
                    if (TextUtils.isEmpty(title)) {
                        Toast.makeText(this, "請輸入事件標題", Toast.LENGTH_SHORT).show();
                        return;
                    }
                    String category = (String) spCategory.getSelectedItem();
                    String dateStr = etDate.getText().toString().trim();
                    String timeStr = etTime.getText().toString().trim();
                    int duration = 60;
                    try {
                        duration = Integer.parseInt(etDuration.getText().toString().trim());
                    } catch (Exception ignored) {
                    }
                    String notes = etNotes.getText().toString().trim();

                    long rowId = dbHelper.insertCalendarEvent(
                            projectId > 0 ? projectId : null,
                            title, category, dateStr, timeStr, duration, notes
                    );
                    if (rowId > 0) {
                        LocalDate parsed = parseDateOrNull(dateStr);
                        if (parsed != null) {
                            selectedDate = parsed;
                            currentMonth = YearMonth.from(parsed);
                        }
                        refreshAll();
                        Toast.makeText(this, "已新增事件", Toast.LENGTH_SHORT).show();
                    } else {
                        Toast.makeText(this, "新增失敗", Toast.LENGTH_SHORT).show();
                    }
                })
                .setNegativeButton("取消", null)
                .show();
    }

    private void reloadMonthEvents() {
        eventsByDate.clear();
        LocalDate monthStart = currentMonth.atDay(1);
        LocalDate monthEnd = currentMonth.atEndOfMonth();

        loadMilestones(monthStart, monthEnd);
        loadTasks(monthStart, monthEnd);
        loadUserEvents(monthStart, monthEnd);

        for (List<CalendarItem> list : eventsByDate.values()) {
            list.sort(Comparator.comparingInt(item -> item.startMinutes));
        }
    }

    private void loadMilestones(LocalDate start, LocalDate end) {
        SQLiteDatabase db = dbHelper.getReadableDatabase();
        String[] tables = {"project_milestones", "milestones"};
        for (String table : tables) {
            String sql = projectId > 0
                    ? "SELECT title, COALESCE(status,'Pending'), COALESCE(due_date,'') FROM " + table + " WHERE project_id = ? AND due_date IS NOT NULL"
                    : "SELECT title, COALESCE(status,'Pending'), COALESCE(due_date,'') FROM " + table + " WHERE due_date IS NOT NULL";
            String[] args = projectId > 0 ? new String[]{String.valueOf(projectId)} : null;
            try (Cursor c = db.rawQuery(sql, args)) {
                while (c.moveToNext()) {
                    String title = c.getString(0);
                    String status = c.getString(1);
                    String dueRaw = c.getString(2);
                    LocalDate date = parseDateOrNull(dueRaw);
                    if (date == null || date.isBefore(start) || date.isAfter(end)) continue;

                    String upperTitle = title != null ? title.toUpperCase(Locale.ROOT) : "";
                    boolean isExam = upperTitle.contains("EXAM") || upperTitle.contains("TEST") || upperTitle.contains("QUIZ");
                    String category = isExam ? "Exam" : "Milestone";
                    String colorHex = isExam ? "#D97706" : "#004C99";
                    int minutes = extractMinutesOrDefault(dueRaw, isExam ? 13 * 60 + 30 : 10 * 60);

                    addEvent(date, new CalendarItem(
                            -1L,
                            false,
                            title,
                            category,
                            "Status: " + status,
                            formatTimeRange(minutes, minutes + 60),
                            minutes,
                            colorHex
                    ));
                }
                return;
            } catch (Exception ignored) {
            }
        }
    }

    private void loadTasks(LocalDate start, LocalDate end) {
        SQLiteDatabase db = dbHelper.getReadableDatabase();
        String sql = projectId > 0
                ? "SELECT title, COALESCE(status,'Pending'), COALESCE(priority,'Medium'), COALESCE(due_date,'') FROM tasks WHERE project_id = ? AND due_date IS NOT NULL"
                : "SELECT title, COALESCE(status,'Pending'), COALESCE(priority,'Medium'), COALESCE(due_date,'') FROM tasks WHERE due_date IS NOT NULL";
        String[] args = projectId > 0 ? new String[]{String.valueOf(projectId)} : null;

        try (Cursor c = db.rawQuery(sql, args)) {
            while (c.moveToNext()) {
                String title = c.getString(0);
                String status = c.getString(1);
                String priority = c.getString(2);
                String dueRaw = c.getString(3);
                LocalDate date = parseDateOrNull(dueRaw);
                if (date == null || date.isBefore(start) || date.isAfter(end)) continue;

                int minutes = extractMinutesOrDefault(dueRaw, 17 * 60);
                addEvent(date, new CalendarItem(
                        -1L,
                        false,
                        title,
                        "Task",
                        "Status: " + status + " · Priority: " + priority,
                        formatTimeRange(minutes, minutes + 30),
                        minutes,
                        "#0284C7"
                ));
            }
        } catch (Exception ignored) {
        }
    }

    private void loadUserEvents(LocalDate start, LocalDate end) {
        SQLiteDatabase db = dbHelper.getReadableDatabase();
        String sql = projectId > 0
                ? "SELECT id, title, COALESCE(category,'Event'), COALESCE(event_date,''), COALESCE(start_time,'09:00'), COALESCE(duration_minutes,60), COALESCE(notes,'') FROM calendar_events WHERE (project_id = ? OR project_id IS NULL)"
                : "SELECT id, title, COALESCE(category,'Event'), COALESCE(event_date,''), COALESCE(start_time,'09:00'), COALESCE(duration_minutes,60), COALESCE(notes,'') FROM calendar_events";
        String[] args = projectId > 0 ? new String[]{String.valueOf(projectId)} : null;

        try (Cursor c = db.rawQuery(sql, args)) {
            while (c.moveToNext()) {
                long id = c.getLong(0);
                String title = c.getString(1);
                String category = c.getString(2);
                String dateRaw = c.getString(3);
                String startTime = c.getString(4);
                int duration = Math.max(15, c.getInt(5));
                String notes = c.getString(6);

                LocalDate date = parseDateOrNull(dateRaw);
                if (date == null || date.isBefore(start) || date.isAfter(end)) continue;

                int startMin = extractMinutesOrDefault(dateRaw + " " + startTime, 9 * 60);
                String colorHex = categoryColorHex(category);
                String subtitle = TextUtils.isEmpty(notes) ? "Personal Event (長按可刪除)" : notes + " (長按可刪除)";

                addEvent(date, new CalendarItem(
                        id,
                        true,
                        title,
                        category,
                        subtitle,
                        formatTimeRange(startMin, startMin + duration),
                        startMin,
                        colorHex
                ));
            }
        } catch (Exception ignored) {
        }
    }

    private String categoryColorHex(String category) {
        if ("Milestone".equalsIgnoreCase(category)) return "#004C99";
        if ("Task".equalsIgnoreCase(category)) return "#0284C7";
        if ("Exam".equalsIgnoreCase(category)) return "#D97706";
        return "#0D9488";
    }

    private void addEvent(LocalDate date, CalendarItem item) {
        eventsByDate.computeIfAbsent(date, k -> new ArrayList<>()).add(item);
    }

    private void renderMonthGrid() {
        tvMonthTitle.setText(currentMonth.getYear() + "年" + currentMonth.getMonthValue() + "月");
        dayCells.clear();

        LocalDate firstDay = currentMonth.atDay(1);
        int leadingBlanks = firstDay.getDayOfWeek().getValue() % 7;
        for (int i = 0; i < leadingBlanks; i++) {
            dayCells.add(DayCell.blank());
        }

        int daysInMonth = currentMonth.lengthOfMonth();
        LocalDate today = LocalDate.now();
        for (int d = 1; d <= daysInMonth; d++) {
            LocalDate date = currentMonth.atDay(d);
            List<CalendarItem> items = eventsByDate.get(date);
            List<String> colors = new ArrayList<>();
            if (items != null) {
                for (CalendarItem item : items) {
                    if (colors.size() >= 3) break;
                    colors.add(item.categoryColorHex);
                }
            }
            dayCells.add(DayCell.day(date, date.equals(today), colors));
        }
        dayGridAdapter.notifyDataSetChanged();
    }

    private void renderSelectedDateEvents() {
        String dow = selectedDate.getDayOfWeek().getDisplayName(TextStyle.SHORT, Locale.TAIWAN);
        tvSelectedDate.setText("Selected Date: " + selectedDate + " (" + dow + ")");

        selectedDayItems.clear();
        List<CalendarItem> items = eventsByDate.get(selectedDate);
        if (items != null) selectedDayItems.addAll(items);

        tvEventCountBadge.setText(selectedDayItems.size() + " 項");
        boolean empty = selectedDayItems.isEmpty();
        if (cvCalendarEmpty != null) {
            cvCalendarEmpty.setVisibility(empty ? View.VISIBLE : View.GONE);
        }
        if (empty && tvCalendarEvents != null) {
            tvCalendarEvents.setText("No milestones or tasks found for " + selectedDate + ".");
        }
        eventAdapter.notifyDataSetChanged();
    }

    private LocalDate parseDateOrNull(String raw) {
        if (TextUtils.isEmpty(raw) || raw.length() < 10) return null;
        try {
            return LocalDate.parse(raw.substring(0, 10));
        } catch (Exception e) {
            return null;
        }
    }

    private int extractMinutesOrDefault(String raw, int fallbackMinutes) {
        if (raw == null || !raw.contains(":")) return fallbackMinutes;
        try {
            String[] parts = raw.replace("T", " ").split(" ");
            if (parts.length < 2) return fallbackMinutes;
            String[] hm = parts[1].split(":");
            int h = Integer.parseInt(hm[0]);
            int m = hm.length > 1 ? Integer.parseInt(hm[1]) : 0;
            return Math.max(0, Math.min(23 * 60 + 59, h * 60 + m));
        } catch (Exception e) {
            return fallbackMinutes;
        }
    }

    private String formatTimeRange(int startMin, int endMin) {
        int clampedEnd = Math.min(23 * 60 + 59, endMin);
        return String.format(Locale.getDefault(), "%02d:%02d - %02d:%02d",
                startMin / 60, startMin % 60, clampedEnd / 60, clampedEnd % 60);
    }

    private static String periodLabel(int minutes) {
        int h = minutes / 60;
        if (h < 6) return "深夜";
        if (h < 9) return "早上";
        if (h < 12) return "上午";
        if (h < 14) return "中午";
        if (h < 18) return "下午";
        if (h < 21) return "傍晚";
        return "夜晚";
    }

    private static int periodColor(int minutes) {
        int h = minutes / 60;
        if (h < 6) return Color.parseColor("#312E81");
        if (h < 9) return Color.parseColor("#0284C7");
        if (h < 12) return Color.parseColor("#004C99");
        if (h < 14) return Color.parseColor("#D97706");
        if (h < 18) return Color.parseColor("#0D9488");
        if (h < 21) return Color.parseColor("#EA580C");
        return Color.parseColor("#6D28D9");
    }

    private static class DayCell {
        final boolean isBlank;
        final LocalDate date;
        final boolean isToday;
        final List<String> barColors;

        private DayCell(boolean isBlank, LocalDate date, boolean isToday, List<String> barColors) {
            this.isBlank = isBlank;
            this.date = date;
            this.isToday = isToday;
            this.barColors = barColors;
        }

        static DayCell blank() {
            return new DayCell(true, null, false, new ArrayList<>());
        }

        static DayCell day(LocalDate date, boolean isToday, List<String> barColors) {
            return new DayCell(false, date, isToday, barColors);
        }
    }

    private static class CalendarItem {
        final long id;
        final boolean isUserEvent;
        final String title;
        final String category;
        final String subtitle;
        final String timeRange;
        final int startMinutes;
        final String categoryColorHex;

        CalendarItem(long id, boolean isUserEvent, String title, String category,
                     String subtitle, String timeRange, int startMinutes, String categoryColorHex) {
            this.id = id;
            this.isUserEvent = isUserEvent;
            this.title = title;
            this.category = category;
            this.subtitle = subtitle;
            this.timeRange = timeRange;
            this.startMinutes = startMinutes;
            this.categoryColorHex = categoryColorHex;
        }
    }

    private interface OnDateClick {
        void onClick(LocalDate date);
    }

    private interface OnEventLongClick {
        void onLongClick(CalendarItem item);
    }

    private class DayGridAdapter extends RecyclerView.Adapter<DayGridAdapter.VH> {
        private final List<DayCell> items;
        private final OnDateClick listener;

        DayGridAdapter(List<DayCell> items, OnDateClick listener) {
            this.items = items;
            this.listener = listener;
        }

        @NonNull
        @Override
        public VH onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            LinearLayout cell = new LinearLayout(parent.getContext());
            cell.setOrientation(LinearLayout.VERTICAL);
            cell.setGravity(Gravity.CENTER_HORIZONTAL);
            cell.setMinimumHeight(dp(parent, 54));
            cell.setPadding(dp(parent, 3), dp(parent, 4), dp(parent, 3), dp(parent, 4));
            cell.setLayoutParams(new RecyclerView.LayoutParams(
                    ViewGroup.LayoutParams.MATCH_PARENT,
                    ViewGroup.LayoutParams.WRAP_CONTENT
            ));

            TextView tvDay = new TextView(parent.getContext());
            tvDay.setTextSize(14f);
            tvDay.setGravity(Gravity.CENTER);
            int circleSize = dp(parent, 28);
            cell.addView(tvDay, new LinearLayout.LayoutParams(circleSize, circleSize));

            LinearLayout bars = new LinearLayout(parent.getContext());
            bars.setOrientation(LinearLayout.VERTICAL);
            bars.setLayoutParams(new LinearLayout.LayoutParams(
                    ViewGroup.LayoutParams.MATCH_PARENT,
                    ViewGroup.LayoutParams.WRAP_CONTENT
            ));
            bars.setPadding(dp(parent, 2), dp(parent, 2), dp(parent, 2), 0);
            cell.addView(bars);
            return new VH(cell, tvDay, bars);
        }

        @Override
        public void onBindViewHolder(@NonNull VH holder, int position) {
            DayCell cell = items.get(position);
            holder.bars.removeAllViews();

            if (cell.isBlank) {
                holder.tvDay.setText("");
                holder.tvDay.setBackground(null);
                holder.itemView.setOnClickListener(null);
                return;
            }

            holder.tvDay.setText(String.valueOf(cell.date.getDayOfMonth()));
            boolean isSelected = cell.date.equals(selectedDate);

            if (isSelected) {
                GradientDrawable bg = new GradientDrawable();
                bg.setShape(GradientDrawable.OVAL);
                bg.setColor(Color.parseColor("#004C99"));
                holder.tvDay.setBackground(bg);
                holder.tvDay.setTextColor(Color.WHITE);
            } else if (cell.isToday) {
                GradientDrawable bg = new GradientDrawable();
                bg.setShape(GradientDrawable.OVAL);
                bg.setStroke(dp(holder.itemView, 1), Color.parseColor("#004C99"));
                holder.tvDay.setBackground(bg);
                holder.tvDay.setTextColor(Color.parseColor("#004C99"));
            } else {
                holder.tvDay.setBackground(null);
                holder.tvDay.setTextColor(Color.parseColor("#0F172A"));
            }

            for (String hex : cell.barColors) {
                View line = new View(holder.itemView.getContext());
                LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(
                        ViewGroup.LayoutParams.MATCH_PARENT,
                        dp(holder.itemView, 3)
                );
                lp.topMargin = dp(holder.itemView, 2);
                line.setLayoutParams(lp);
                GradientDrawable barBg = new GradientDrawable();
                barBg.setCornerRadius(dp(holder.itemView, 2));
                barBg.setColor(Color.parseColor(hex));
                line.setBackground(barBg);
                holder.bars.addView(line);
            }

            holder.itemView.setOnClickListener(v -> listener.onClick(cell.date));
        }

        @Override
        public int getItemCount() {
            return items.size();
        }

        private int dp(View v, int value) {
            return Math.round(value * v.getResources().getDisplayMetrics().density);
        }

        class VH extends RecyclerView.ViewHolder {
            final TextView tvDay;
            final LinearLayout bars;

            VH(View itemView, TextView tvDay, LinearLayout bars) {
                super(itemView);
                this.tvDay = tvDay;
                this.bars = bars;
            }
        }
    }

    private static class EventTimelineAdapter extends RecyclerView.Adapter<EventTimelineAdapter.VH> {
        private final List<CalendarItem> items;
        private final OnEventLongClick longClickListener;

        EventTimelineAdapter(List<CalendarItem> items, OnEventLongClick longClickListener) {
            this.items = items;
            this.longClickListener = longClickListener;
        }

        @NonNull
        @Override
        public VH onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            LinearLayout card = new LinearLayout(parent.getContext());
            card.setOrientation(LinearLayout.HORIZONTAL);
            card.setBackgroundColor(Color.WHITE);
            card.setPadding(24, 20, 24, 20);
            RecyclerView.LayoutParams lp = new RecyclerView.LayoutParams(
                    ViewGroup.LayoutParams.MATCH_PARENT,
                    ViewGroup.LayoutParams.WRAP_CONTENT
            );
            lp.bottomMargin = 16;
            card.setLayoutParams(lp);

            View stripe = new View(parent.getContext());
            LinearLayout.LayoutParams stripeLp = new LinearLayout.LayoutParams(10, ViewGroup.LayoutParams.MATCH_PARENT);
            stripeLp.rightMargin = 20;
            card.addView(stripe, stripeLp);

            LinearLayout body = new LinearLayout(parent.getContext());
            body.setOrientation(LinearLayout.VERTICAL);
            body.setLayoutParams(new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f));

            LinearLayout tags = new LinearLayout(parent.getContext());
            tags.setOrientation(LinearLayout.HORIZONTAL);
            TextView tvPeriod = makeTag(parent);
            TextView tvCategory = makeTag(parent);
            LinearLayout.LayoutParams tagLp = new LinearLayout.LayoutParams(
                    ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT
            );
            tagLp.rightMargin = 12;
            tags.addView(tvPeriod, tagLp);
            tags.addView(tvCategory);
            body.addView(tags);

            TextView tvTitle = new TextView(parent.getContext());
            tvTitle.setTextSize(15f);
            tvTitle.setTypeface(null, Typeface.BOLD);
            tvTitle.setTextColor(Color.parseColor("#0F172A"));
            tvTitle.setPadding(0, 8, 0, 2);
            body.addView(tvTitle);

            TextView tvMeta = new TextView(parent.getContext());
            tvMeta.setTextSize(12.5f);
            tvMeta.setTextColor(Color.parseColor("#475569"));
            body.addView(tvMeta);

            card.addView(body);
            return new VH(card, stripe, tvPeriod, tvCategory, tvTitle, tvMeta);
        }

        private TextView makeTag(ViewGroup parent) {
            TextView tv = new TextView(parent.getContext());
            tv.setTextSize(11f);
            tv.setTypeface(null, Typeface.BOLD);
            tv.setTextColor(Color.WHITE);
            tv.setPadding(16, 4, 16, 4);
            return tv;
        }

        @Override
        public void onBindViewHolder(@NonNull VH holder, int position) {
            CalendarItem item = items.get(position);
            int pColor = periodColor(item.startMinutes);
            int cColor = Color.parseColor(item.categoryColorHex);

            holder.stripe.setBackgroundColor(cColor);

            GradientDrawable periodBg = new GradientDrawable();
            periodBg.setCornerRadius(16f);
            periodBg.setColor(pColor);
            holder.tvPeriod.setBackground(periodBg);
            holder.tvPeriod.setText(periodLabel(item.startMinutes));

            GradientDrawable catBg = new GradientDrawable();
            catBg.setCornerRadius(16f);
            catBg.setColor(cColor);
            holder.tvCategory.setBackground(catBg);
            holder.tvCategory.setText(item.category);

            holder.tvTitle.setText(item.title);
            holder.tvMeta.setText(item.timeRange + "  ·  " + item.subtitle);

            holder.itemView.setOnLongClickListener(v -> {
                if (longClickListener != null && item.isUserEvent) {
                    longClickListener.onLongClick(item);
                    return true;
                }
                return false;
            });
        }

        @Override
        public int getItemCount() {
            return items.size();
        }

        static class VH extends RecyclerView.ViewHolder {
            final View stripe;
            final TextView tvPeriod;
            final TextView tvCategory;
            final TextView tvTitle;
            final TextView tvMeta;

            VH(View itemView, View stripe, TextView tvPeriod, TextView tvCategory, TextView tvTitle, TextView tvMeta) {
                super(itemView);
                this.stripe = stripe;
                this.tvPeriod = tvPeriod;
                this.tvCategory = tvCategory;
                this.tvTitle = tvTitle;
                this.tvMeta = tvMeta;
            }
        }
    }
}
