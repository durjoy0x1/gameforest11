package android.database;
public interface Cursor extends java.io.Closeable { boolean moveToNext(); boolean moveToFirst(); int getColumnIndexOrThrow(String c); boolean isNull(int i); String getString(int i); long getLong(int i); int getInt(int i); void close(); }
