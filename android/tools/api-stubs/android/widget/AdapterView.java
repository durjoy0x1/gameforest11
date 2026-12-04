package android.widget; public abstract class AdapterView<T extends Adapter> extends android.view.ViewGroup { public interface OnItemClickListener { void onItemClick(AdapterView<?> p, android.view.View v, int pos, long id); }
 public void setOnItemClickListener(OnItemClickListener l){} public void setEmptyView(android.view.View v){} }
