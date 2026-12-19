package com.example.teambox_alpha;

import android.content.Context;
import android.util.Log;

import org.json.JSONException;
import org.json.JSONObject;

import java.io.File;
import java.io.FileOutputStream;
import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.security.GeneralSecurityException;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;

import javax.crypto.Mac;
import javax.crypto.spec.SecretKeySpec;

public final class RootSecurityAuditVault {

    private static final String TAG = "RootSecurityAuditVault";
    private static final String VAULT_DIR_NAME = ".tbx_root_vault";
    private static final String AUDIT_FILE_NAME = ".root_anomaly_journal.dat";
    // 測試用簽章密鑰（正式版可改存 AndroidKeyStore）
    private static final String HMAC_KEY = "TeamBox_Alpha_Root_Audit_Secret_Key_2026";

    private RootSecurityAuditVault() {
    }

    public static void recordAnomaly(
            Context context,
            int userId,
            String username,
            String email,
            String detectionLayer,
            String reason
    ) {
        if (context == null) return;

        Context appCtx = context.getApplicationContext();
        File vaultDir = new File(appCtx.getFilesDir(), VAULT_DIR_NAME);
        if (!vaultDir.exists() && !vaultDir.mkdirs()) {
            Log.e(TAG, "Failed to initialize private vault directory");
            return;
        }

        File auditFile = new File(vaultDir, AUDIT_FILE_NAME);
        String timestamp = new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss.SSSZ", Locale.US)
                .format(new Date());

        JSONObject entry = new JSONObject();
        try {
            entry.put("timestamp", timestamp);
            entry.put("event", "ANOMALOUS_ROOT_LOGIN");
            entry.put("detection_layer", detectionLayer);
            entry.put("reason", reason);
            entry.put("user_id", userId);
            entry.put("username", username != null ? username : "");
            entry.put("email", email != null ? email : "");
            entry.put("sig", signPayload(
                    timestamp + "|" + detectionLayer + "|" + userId + "|" + reason
            ));
        } catch (JSONException e) {
            Log.e(TAG, "Failed to build audit entry", e);
            return;
        }

        String line = entry.toString() + "\n";

        // 寫入前先恢復可寫狀態，追加完成後立刻設為唯讀，降低一般檔案操作覆寫/刪除的機會
        if (auditFile.exists()) {
            auditFile.setWritable(true, true);
        }

        try (FileOutputStream fos = new FileOutputStream(auditFile, true)) {
            fos.write(line.getBytes(StandardCharsets.UTF_8));
            fos.flush();
        } catch (IOException e) {
            Log.e(TAG, "Failed to write root anomaly audit record", e);
        } finally {
            auditFile.setReadable(true, true);
            auditFile.setWritable(false, false);
        }

        Log.w(TAG, "Recorded root anomaly at [" + detectionLayer + "]: " + reason);
    }

    private static String signPayload(String data) {
        try {
            Mac mac = Mac.getInstance("HmacSHA256");
            SecretKeySpec secretKey = new SecretKeySpec(
                    HMAC_KEY.getBytes(StandardCharsets.UTF_8),
                    "HmacSHA256"
            );
            mac.init(secretKey);
            byte[] rawHmac = mac.doFinal(data.getBytes(StandardCharsets.UTF_8));
            StringBuilder hex = new StringBuilder(rawHmac.length * 2);
            for (byte b : rawHmac) {
                hex.append(String.format(Locale.US, "%02x", b));
            }
            return hex.toString();
        } catch (GeneralSecurityException e) {
            return "UNAVAILABLE";
        }
    }
}
