# GF Payments — Android merchant-SMS phone app

Reads bKash / Nagad / Rocket **merchant payment SMS** on your shop phone(s) and syncs them, securely,
to your GAME FOREST website, which then verifies customers' Transaction IDs.

## Build (Android Studio)
1. Install Android Studio (it includes JDK 17 and the Android SDK).
2. *File → Open* → select this `android/` folder. Let Gradle sync (Gradle 8.7, Android Gradle Plugin 8.5.2, compileSdk 34).
3. Plug in the phone with USB debugging, or build an APK: *Build → Generate Signed App Bundle / APK → APK*.
   Keep the signing key safe; updates must be signed with the same key.
4. Minimum Android 8.0. The app is sideloaded: apps that read SMS cannot be published on Google Play without
   Google's special approval.

Release builds only talk to `https://` servers. A **debug** build also allows `http://` (for testing against XAMPP
on your Wi-Fi, e.g. `http://192.168.1.10/gameforest/public`). The server then also needs
`'device_api_allow_http' => true` in `config/config.php`. Never use that on the live site.

## Set up a phone
1. Website admin → **Payment Verification → Payment phones → Register a payment phone**. Enter the phone's
   merchant wallet numbers (the same numbers as in Payment Settings). Copy the **Server URL, Device ID and
   secret** shown. The secret is shown only once.
2. On the phone: open **GF Payments → Settings**, enter the three values, then tap **Save & test connection**.
3. Grant **SMS permission**, and tap **Allow background sync (battery optimisation)**. On Xiaomi / Oppo / Vivo /
   Realme phones also enable **Autostart** and set battery to **Unrestricted** for the app.
4. Send a small real payment (e.g. ৳10) to each merchant number. Then, in the admin panel → Payment Verification,
   use **Test with a real payment** with its Transaction ID. When every readiness check is ticked, switch on
   automatic confirmation.

## What the app does
* It keeps only SMS from `25274-bKash`, `62423-NAGAD` and `16216-Rocket`. All other SMS are ignored and never stored.
* Every recognised SMS is written to the phone's database first. While offline, nothing is lost; the stored rows
  are the upload queue.
* It syncs after each new SMS, as soon as the network returns, every 15 minutes, and when you tap **Sync now**.
* Unsupported messages from these senders (new formats, cash-outs, promotions) are never matched. They are kept on
  the phone under *Draft / Archive* and sent to the admin's **Unsupported SMS** inbox.
* The main screen shows the connection state, last successful sync, last error, waiting SMS, and what to fix.
* The phone never confirms an order. It only uploads the original SMS and reports possible matches. The server
  re-reads each SMS itself and applies all verification rules.

## Security
* Each request is signed with HMAC-SHA256 (device secret). It also carries a timestamp and a single-use nonce,
  so a replayed request is refused.
* The device secret is stored encrypted with an Android Keystore key. App data is excluded from backups and
  device-to-device transfer.
* Removing a phone in the admin panel revokes it immediately; the SMS it uploaded stay in the history.

## Code layout
* `core/` is pure Java with no Android dependency: SMS parser, local matcher, request signing, JSON, and the
  **SyncEngine / DeviceApi** used by the app. Because it has no Android dependency, the exact sync code is tested
  against the real PHP server:
  * `./gradlew :core:test` runs the unit tests.
  * The phone↔server integration test `core/src/test/java/com/gameforest/core/sync/SyncServerIT.java` runs when
    `GF_IT_SITE` and `GF_IT_URL` point at a test site (see `tests/run_all.sh`).
* `app/` is the Android shell: SMS receiver, inbox scan, SQLite store (`LocalStore`), encrypted settings, WorkManager
  sync and screens.
* `tools/api-stubs/` holds signature stubs of the Android/AndroidX APIs the app uses. They let `javac` type-check
  the app without the Android SDK. They are a check only, not a substitute for a real Gradle build.
