package android.database.sqlite;
public abstract class SQLiteOpenHelper { public SQLiteOpenHelper(android.content.Context c, String n, SQLiteDatabase.CursorFactory f, int v){}
 public SQLiteDatabase getWritableDatabase(){return null;} public SQLiteDatabase getReadableDatabase(){return null;}
 public abstract void onCreate(SQLiteDatabase db); public abstract void onUpgrade(SQLiteDatabase db, int o, int n); }
