package android.database.sqlite;
import android.content.ContentValues; import android.database.Cursor;
public final class SQLiteDatabase { public static final int CONFLICT_IGNORE=4, CONFLICT_REPLACE=5;
 public void execSQL(String s){} public void execSQL(String s, Object[] a){}
 public long insertWithOnConflict(String t, String n, ContentValues v, int c){return 0;}
 public int update(String t, ContentValues v, String w, String[] a){return 0;} public int delete(String t, String w, String[] a){return 0;}
 public Cursor query(String t, String[] c, String s, String[] a, String g, String h, String o, String l){return null;}
 public Cursor rawQuery(String s, String[] a){return null;}
 public interface CursorFactory {} }
