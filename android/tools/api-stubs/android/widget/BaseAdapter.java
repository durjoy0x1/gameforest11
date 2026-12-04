package android.widget; public abstract class BaseAdapter implements ListAdapter { public void notifyDataSetChanged(){}
 public abstract int getCount(); public abstract Object getItem(int i); public abstract long getItemId(int i); public abstract android.view.View getView(int i, android.view.View v, android.view.ViewGroup p); }
