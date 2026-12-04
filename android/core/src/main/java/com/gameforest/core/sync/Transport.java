package com.gameforest.core.sync;

import java.io.IOException;
import java.util.Map;

/** One HTTP exchange. {@link HttpTransport} on phones; tests can wrap it to simulate failures. */
public interface Transport {
    final class Response {
        public final int code;
        public final String body;

        public Response(int code, String body) { this.code = code; this.body = body; }
    }

    Response send(String method, String url, Map<String, String> headers, byte[] body) throws IOException;
}
