package com.example.teambox_alpha;

import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.os.Bundle;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.ImageButton;
import android.widget.TextView;

import androidx.activity.EdgeToEdge;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import java.util.ArrayList;
import java.util.List;

public class AssessmentActivity extends AppCompatActivity {

    private TeamBoxMetaDBhelper dbHelper;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        setContentView(R.layout.activity_assessment);

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.flAssessmentRoot), (v, insets) -> {
            Insets bars = insets.getInsets(WindowInsetsCompat.Type.systemBars());
            v.setPadding(bars.left, bars.top, bars.right, bars.bottom);
            return insets;
        });
        if (getSupportActionBar() != null) getSupportActionBar().hide();

        ImageButton btBack = findViewById(R.id.btBackAssessment);
        if (btBack != null) btBack.setOnClickListener(v -> finish());

        RecyclerView rv = findViewById(R.id.rvAssessments);
        TextView tvEmpty = findViewById(R.id.tvAssessmentEmpty);
        rv.setLayoutManager(new LinearLayoutManager(this));

        List<String> items = new ArrayList<>();
        dbHelper = new TeamBoxMetaDBhelper(this);
        SQLiteDatabase db = dbHelper.getReadableDatabase();

        try (Cursor c = db.rawQuery(
                "SELECT COALESCE(title, 'Assessment'), COALESCE(status, 'Pending'), COALESCE(score, '') FROM assessments ORDER BY id DESC",
                null
        )) {
            while (c.moveToNext()) {
                String line = c.getString(0) + " · " + c.getString(1);
                String score = c.getString(2);
                if (!score.isEmpty()) line += " (" + score + ")";
                items.add(line);
            }
        } catch (Exception ignored) {
        }

        if (items.isEmpty()) {
            tvEmpty.setVisibility(View.VISIBLE);
        } else {
            tvEmpty.setVisibility(View.GONE);
            rv.setAdapter(new SimpleListAdapter(items));
        }
    }

    private static class SimpleListAdapter extends RecyclerView.Adapter<SimpleListAdapter.VH> {
        private final List<String> data;
        SimpleListAdapter(List<String> data) { this.data = data; }

        @NonNull @Override
        public VH onCreateViewHolder(@NonNull ViewGroup parent, int viewType) {
            View v = LayoutInflater.from(parent.getContext()).inflate(android.R.layout.simple_list_item_1, parent, false);
            return new VH(v);
        }

        @Override
        public void onBindViewHolder(@NonNull VH holder, int position) {
            holder.tv.setText(data.get(position));
        }

        @Override public int getItemCount() { return data.size(); }

        static class VH extends RecyclerView.ViewHolder {
            final TextView tv;
            VH(View v) { super(v); tv = v.findViewById(android.R.id.text1); }
        }
    }
}
