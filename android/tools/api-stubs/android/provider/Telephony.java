package android.provider;
public final class Telephony { public static final class Sms { public static final String DATE="date", ADDRESS="address", BODY="body";
 public static final class Inbox { public static final android.net.Uri CONTENT_URI = null; }
 public static final class Intents { public static final String SMS_RECEIVED_ACTION="android.provider.Telephony.SMS_RECEIVED"; public static android.telephony.SmsMessage[] getMessagesFromIntent(android.content.Intent i){return null;} } } }
