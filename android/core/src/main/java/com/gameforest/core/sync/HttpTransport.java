package com.gameforest.core.sync;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.Map;

/** HttpURLConnection transport (available on Android and on the JVM). */
public final class HttpTransport implements Transport {
    @Override
    public Response send(String method, String url, Map<String, String> headers, byte[] body) throws IOException {
        HttpURLConnection c = (HttpURLConnection) new URL(url).openConnection();
        try {
            c.setConnectTimeout(15000);
            c.setReadTimeout(30000);
            c.setInstanceFollowRedirects(false);
            c.setRequestMethod(method);
            for (Map.Entry<String, String> h : headers.entrySet()) c.setRequestProperty(h.getKey(), h.getValue());
            if ("POST".equals(method)) {
                c.setDoOutput(true);
                // No fixed-length streaming mode: with it, HttpURLConnection drops the body of a 401 response
                // (getErrorStream() == null), so the phone could not read "clock_skew" / "device_removed".
                try (OutputStream os = c.getOutputStream()) { os.write(body); }
            }
            int code = c.getResponseCode();
            InputStream in;
            try { in = code >= 400 ? c.getErrorStream() : c.getInputStream(); } catch (IOException e) { in = null; }
            ByteArrayOutputStream b = new ByteArrayOutputStream();
            if (in != null) {
                try (InputStream is = in) { byte[] buf = new byte[8192]; int n; while ((n = is.read(buf)) > 0) b.write(buf, 0, n); }
            }
            return new Response(code, new String(b.toByteArray(), StandardCharsets.UTF_8));
        } finally {
            c.disconnect();
        }
    }
}
