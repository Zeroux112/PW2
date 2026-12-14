# Nocturnal — Lost and Found

**Practical Work 2**   
**Authors:** Md Nafis Bin Siddiquei and Robin Kuri  
**Contact:** nafis.siddiquei@knf.stud.vu.lt
**Year:** 2026

Nocturnal helps students report lost and found items, browse listings, submit claims, and arrange item handovers.

## Technology

- HTML, CSS, JavaScript
- PHP with PDO prepared statements
- MariaDB, managed through phpMyAdmin
- Apache and XAMPP

## Install and run on another computer

1. Install XAMPP and start **Apache** and **MySQL/MariaDB**.
2. Copy the project folder into XAMPP’s `htdocs` directory. Keep the `uploads` folder and its images.
   - macOS: `/Applications/XAMPP/xamppfiles/htdocs/PW2`
   - Windows: `C:\xampp\htdocs\PW2`
3. Open `http://localhost/phpmyadmin`.
4. Create a database named `nocturnal_db`, using `utf8mb4` if asked.
5. Select `nocturnal_db`, choose **Import**, and import `database/nocturnal_db.sql`.
6. In phpMyAdmin’s SQL tab, create the application database account. Replace the example password with a new password for that computer:

   ```sql
   CREATE USER 'nocturnal_app'@'localhost'
   IDENTIFIED BY 'REPLACE_WITH_A_LOCAL_PASSWORD';

   GRANT SELECT, INSERT, UPDATE, DELETE
   ON nocturnal_db.*
   TO 'nocturnal_app'@'localhost';
   ```

   If the user already exists, change its password with:

   ```sql
   ALTER USER 'nocturnal_app'@'localhost'
   IDENTIFIED BY 'REPLACE_WITH_A_LOCAL_PASSWORD';
   ```

7. Edit `Includes/db.php`. Set its database username and password to match the account created above. Keep the database name as `nocturnal_db`. Do not share real database passwords.
8. Give the Apache process permission to write to `uploads`.
   - **macOS/Linux:** Allow the account running Apache to write to the folder.
   - **Windows:** Open the folder’s **Properties → Security** settings and allow the account running Apache to modify files.
9. Open `http://localhost/PW2/` in a browser and create a student account using **Sign Up**.

## Use the website

1. **Create an account:** Open **Sign Up** and provide a student ID, name, phone, email, and password.
2. **Log in:** Use your student ID and password on **Student Login**.
3. **Report a lost item:** Choose **File for Lost Item**, enter the item details, optionally add a photo, and submit.
4. **Report a found item:** Choose **File for Found Item**, enter where it was found and the item details, optionally add a photo, and submit.
5. **Browse and filter listings:** Open **Lost Items**. Filter by report type, item name, or category. Use the view control to switch between card and list layouts.
6. **Contact the owner of a lost item:** Open the owner-details section on a lost listing to view the listed contact details.
7. **Claim a found item:** Open **Claim a Finding**, select an available found item, provide the requested claim and meeting details, and submit.
8. **Respond to a claim:** The finder opens **Notifications** and approves or declines the claim. A declined claim can include a reason.
9. **Complete an approved handover:** After pickup, the finder marks the handover complete. The claim becomes completed and the item is marked as handed over.
10. **Manage your reports:** Open **Profile Settings → My Reports** to view your reports, edit a report, or delete one you own. Confirm deletion when prompted.
11. **Update account details:** In **Profile Settings**, enter your current password to change your email or password.
12. **View and print your summary:** Open the summary from **My Reports** and use the browser’s print option.
13. **Log out:** Use **Log Out** in Profile Settings.

## Project files

- `Includes/` — database connection and shared PHP files
- `Pages/` — website pages and features
- `Styles/` — stylesheets
- `uploads/` — uploaded item photos
- `database/nocturnal_db.sql` — exported database

## Remove a test account

There is no account-deletion option in the website. To remove a test account, identify its `user_id` in phpMyAdmin and delete its related notifications, claims, and listings before deleting the user. Back up the database first; deleting the account also deletes its listings and related claims.

## Notes and limitations

- Each computer needs its own XAMPP setup, database import, database account, and upload-folder permissions.
- Uploaded photos are files, so they must be copied with the project; they are not stored in the SQL database.
- The project is designed to run locally through XAMPP.
- The password-reset page does not send an email or verify email ownership. Use it only with test accounts.

## AI Usage
We used ChatGPT to plan the workflow and troubleshoot errors and help with php. As we used our code from our previous website mostly, most of the work was done by us without the help of AI.

