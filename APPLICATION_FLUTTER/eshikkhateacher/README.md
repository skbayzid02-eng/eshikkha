# e-Shikkha Teacher Mobile App

Official Flutter mobile application for **e-Shikkha** teachers (`com.bayzid.eshikkhateacher`).

## Key Modules
- **Authentication & Security**: Production HTTPS API (`https://eshikkha.edu.bd`), encrypted token vault, centralized 401 session expiry, and encrypted offline storage scoped by `(teacher_user_id, institution_id)`.
- **Attendance & QR Scanning**: Class attendance, Gate attendance, QR camera scanning, Teacher's own Check-in/Check-out with GPS geofencing, Monthly/Yearly Attendance Calendar, and Absent Guardian Push Alerts.
- **Academic & Examinations**: Marks Entry, Homework Management (create/edit/grade), Daily Class Reports, Teaching Materials (PDF/Image upload), Syllabus Progress, and Real Student Performance & Weak Student Identification.
- **Communication & Support**: Guardian Communication, Class Notice Composer, Teacher-to-Teacher & Teacher-to-Admin In-App Chat, Firebase FCM Push Notifications, and Complaint & Support Box.
- **Administration & Utilities**: Teacher Leave Management, Student Fee Collection & Ledger, Auto Bell & Class Routine (offline-capable), Bilingual UI (Bangla / English), and Offline-First Auto Sync.

## Environment & Production Build

### 1. Configure Release Keystore (Android)
Create `android/key.properties` (never commit to Git):
```properties
storePassword=YOUR_STORE_PASSWORD
keyPassword=YOUR_KEY_PASSWORD
keyAlias=upload
storeFile=../upload-keystore.jks
```

### 2. Configure Firebase FCM (Android)
Place your Firebase project's `google-services.json` into `android/app/google-services.json`. The Gradle build automatically applies `com.google.gms.google-services` when present.

### 3. Build Production Release APK / AAB
```bash
flutter pub get
flutter build apk --release --dart-define=ESHIKKHA_API_ORIGIN=https://eshikkha.edu.bd
# or Play Store App Bundle:
flutter build appbundle --release --dart-define=ESHIKKHA_API_ORIGIN=https://eshikkha.edu.bd
```

### 4. Run Tests & Static Analysis
```bash
flutter analyze
flutter test --concurrency=1
```
