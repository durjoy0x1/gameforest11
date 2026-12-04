package android.app;
public class Activity extends android.content.Context { protected void onCreate(android.os.Bundle b){} protected void onResume(){} protected void onPause(){}
 public void setContentView(int id){} public <T extends android.view.View> T findViewById(int id){return null;} public android.content.Context getApplicationContext(){return this;}
 public final void requestPermissions(String[] p, int c){} public void onRequestPermissionsResult(int c, String[] p, int[] r){} public final void runOnUiThread(Runnable r){} public boolean shouldShowRequestPermissionRationale(String p){return false;} }
