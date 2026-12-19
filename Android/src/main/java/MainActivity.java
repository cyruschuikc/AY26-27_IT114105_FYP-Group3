package com.example.teambox_alpha;

import android.Manifest;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.database.sqlite.SQLiteDatabase;
import android.location.Location;
import android.location.LocationListener;
import android.location.LocationManager;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.os.SystemClock;
import android.text.TextUtils;
import android.util.Log;
import android.view.View;
import android.widget.Button;
import android.widget.TextView;

import androidx.activity.EdgeToEdge;
import androidx.activity.result.ActivityResultLauncher;
import androidx.activity.result.contract.ActivityResultContracts;
import androidx.annotation.NonNull;
import androidx.appcompat.app.AppCompatActivity;
import androidx.core.content.ContextCompat;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.net.HttpURLConnection;
import java.net.URL;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;
import java.util.TimeZone;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public class MainActivity extends AppCompatActivity {

    private static final String TAG = "TeamBoxMainActivity";

    private TextView tvGnssClockTime;
    private TextView tvGnssDateText;
    private TextView tvTimeSourceBadge;
    private TextView tvWeatherSummary;

    private LocationManager locationManager;
    private boolean hasGnssFix = false;
    private long gnssAnchorEpochMs = 0L;
    private long gnssAnchorElapsedMs = 0L;

    private double latestLat = 22.2841;
    private double latestLon = 114.2199;
    private boolean weatherFetchedOnce = false;

    private final Handler clockHandler = new Handler(Looper.getMainLooper());
    private final ExecutorService weatherExecutor = Executors.newSingleThreadExecutor();

    private final ActivityResultLauncher<String[]> locationPermissionLauncher =
            registerForActivityResult(new ActivityResultContracts.RequestMultiplePermissions(), result -> {
                startGnssTracking();
                fetchWeatherAsync(latestLat, latestLon);
            });

    private final LocationListener gnssListener = new LocationListener() {
        @Override
        public void onLocationChanged(@NonNull Location location) {
            if (location.getTime() > 0L) {
                hasGnssFix = true;
                gnssAnchorEpochMs = location.getTime();
                gnssAnchorElapsedMs = location.getElapsedRealtimeNanos() / 1_000_000L;
            }
            latestLat = location.getLatitude();
            latestLon = location.getLongitude();
            if (!weatherFetchedOnce) {
                weatherFetchedOnce = true;
                fetchWeatherAsync(latestLat, latestLon);
            }
        }

        @Override
        public void onProviderEnabled(@NonNull String provider) {
        }

        @Override
        public void onProviderDisabled(@NonNull String provider) {
        }
    };

    private final Runnable clockTicker = new Runnable() {
        @Override
        public void run() {
            updateClockAndDateViews();
            clockHandler.postDelayed(this, 1000L);
        }
    };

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
        if (getSupportActionBar() != null) {
            getSupportActionBar().hide();
        }

        initMetaDatabase();
        initClockAndWeather();

        Button btnEnter = findViewById(R.id.button);
        if (btnEnter != null) {
            btnEnter.setOnClickListener(v -> {
                Intent intent = new Intent(MainActivity.this, LoginActivity.class);
                startActivity(intent);
            });
        }
    }

    @Override
    protected void onResume() {
        super.onResume();
        startGnssTracking();
        clockHandler.removeCallbacks(clockTicker);
        clockHandler.post(clockTicker);
    }

    @Override
    protected void onPause() {
        super.onPause();
        releaseClockAndWeather();
    }

    @Override
    protected void onDestroy() {
        super.onDestroy();
        releaseClockAndWeather();
        weatherExecutor.shutdownNow();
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

    private void initClockAndWeather() {
        tvGnssClockTime = findViewById(R.id.tvGnssClockTime);
        tvGnssDateText = findViewById(R.id.tvGnssDateText);
        tvTimeSourceBadge = findViewById(R.id.tvTimeSourceBadge);
        tvWeatherSummary = findViewById(R.id.tvWeatherSummary);

        locationManager = (LocationManager) getSystemService(LOCATION_SERVICE);

        if (hasLocationPermission()) {
            startGnssTracking();
            fetchWeatherAsync(latestLat, latestLon);
        } else {
            fetchWeatherAsync(latestLat, latestLon);
            locationPermissionLauncher.launch(new String[]{
                    Manifest.permission.ACCESS_FINE_LOCATION,
                    Manifest.permission.ACCESS_COARSE_LOCATION
            });
        }

        updateClockAndDateViews();
    }

    private boolean hasLocationPermission() {
        boolean fine = ContextCompat.checkSelfPermission(this, Manifest.permission.ACCESS_FINE_LOCATION)
                == PackageManager.PERMISSION_GRANTED;
        boolean coarse = ContextCompat.checkSelfPermission(this, Manifest.permission.ACCESS_COARSE_LOCATION)
                == PackageManager.PERMISSION_GRANTED;
        return fine || coarse;
    }

    private void startGnssTracking() {
        if (locationManager == null || !hasLocationPermission()) return;
        try {
            Location lastGps = locationManager.getLastKnownLocation(LocationManager.GPS_PROVIDER);
            if (lastGps != null) {
                if (lastGps.getTime() > 0L) {
                    hasGnssFix = true;
                    gnssAnchorEpochMs = lastGps.getTime();
                    gnssAnchorElapsedMs = lastGps.getElapsedRealtimeNanos() / 1_000_000L;
                }
                latestLat = lastGps.getLatitude();
                latestLon = lastGps.getLongitude();
            }
            if (locationManager.isProviderEnabled(LocationManager.GPS_PROVIDER)) {
                locationManager.requestLocationUpdates(
                        LocationManager.GPS_PROVIDER,
                        2000L,
                        0f,
                        gnssListener,
                        Looper.getMainLooper()
                );
            }
        } catch (SecurityException ignored) {
        }
    }

    private void updateClockAndDateViews() {
        long effectiveEpochMs;
        if (hasGnssFix && gnssAnchorEpochMs > 0L) {
            long elapsedSinceFix = Math.max(0L, SystemClock.elapsedRealtime() - gnssAnchorElapsedMs);
            effectiveEpochMs = gnssAnchorEpochMs + elapsedSinceFix;
        } else {
            effectiveEpochMs = System.currentTimeMillis();
        }

        Date nowDate = new Date(effectiveEpochMs);
        TimeZone tz = TimeZone.getDefault();

        SimpleDateFormat timeFmt = new SimpleDateFormat("HH:mm:ss", Locale.getDefault());
        timeFmt.setTimeZone(tz);

        SimpleDateFormat dateFmt = new SimpleDateFormat("yyyy-MM-dd (EEE)", Locale.getDefault());
        dateFmt.setTimeZone(tz);

        if (tvGnssClockTime != null) {
            tvGnssClockTime.setText(timeFmt.format(nowDate));
        }
        if (tvGnssDateText != null) {
            tvGnssDateText.setText(dateFmt.format(nowDate));
        }
        if (tvTimeSourceBadge != null) {
            tvTimeSourceBadge.setText(hasGnssFix ? "GNSS" : "SYS");
        }
    }

    private void fetchWeatherAsync(double lat, double lon) {
        weatherExecutor.execute(() -> {
            HttpURLConnection conn = null;
            try {
                String urlStr = String.format(
                        Locale.US,
                        "https://api.open-meteo.com/v1/forecast?latitude=%.4f&longitude=%.4f" +
                                "&current=relative_humidity_2m" +
                                "&daily=temperature_2m_max,temperature_2m_min" +
                                "&timezone=auto&forecast_days=1",
                        lat, lon
                );
                URL url = new URL(urlStr);
                conn = (HttpURLConnection) url.openConnection();
                conn.setConnectTimeout(6000);
                conn.setReadTimeout(6000);
                conn.setRequestMethod("GET");

                StringBuilder sb = new StringBuilder();
                try (BufferedReader reader = new BufferedReader(
                        new InputStreamReader(conn.getInputStream()))) {
                    String line;
                    while ((line = reader.readLine()) != null) {
                        sb.append(line);
                    }
                }

                JSONObject root = new JSONObject(sb.toString());
                JSONObject current = root.optJSONObject("current");
                JSONObject daily = root.optJSONObject("daily");

                Double humidity = (current != null && current.has("relative_humidity_2m"))
                        ? current.optDouble("relative_humidity_2m") : null;

                Double maxTemp = null;
                Double minTemp = null;
                if (daily != null) {
                    JSONArray maxArr = daily.optJSONArray("temperature_2m_max");
                    JSONArray minArr = daily.optJSONArray("temperature_2m_min");
                    if (maxArr != null && maxArr.length() > 0) {
                        maxTemp = maxArr.optDouble(0);
                    }
                    if (minArr != null && minArr.length() > 0) {
                        minTemp = minArr.optDouble(0);
                    }
                }

                String maxStr = (maxTemp != null && !Double.isNaN(maxTemp))
                        ? String.format(Locale.getDefault(), "%.1f°C", maxTemp) : "--°C";
                String minStr = (minTemp != null && !Double.isNaN(minTemp))
                        ? String.format(Locale.getDefault(), "%.1f°C", minTemp) : "--°C";
                String humStr = (humidity != null && !Double.isNaN(humidity))
                        ? String.format(Locale.getDefault(), "%.0f%%", humidity) : "--%";

                String summary = "H: " + maxStr + " · L: " + minStr + " · Humidity: " + humStr;

                runOnUiThread(() -> {
                    if (tvWeatherSummary != null && !TextUtils.isEmpty(summary)) {
                        tvWeatherSummary.setText(summary);
                    }
                });
            } catch (Exception ignored) {
            } finally {
                if (conn != null) {
                    conn.disconnect();
                }
            }
        });
    }

    private void releaseClockAndWeather() {
        clockHandler.removeCallbacks(clockTicker);
        if (locationManager != null) {
            try {
                locationManager.removeUpdates(gnssListener);
            } catch (Exception ignored) {
            }
        }
    }
}
