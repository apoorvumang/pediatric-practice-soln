# Pediatric Practice Management
This is a php + mysql solution for pediatric practice management. It started with the aim to enable paperless vaccination management for
pediatricians along with providing certain benefits for the patient (such as vaccination reminders, personalized schedule). It now includes other parts of practice management such as invoicing, medical certificates, payment reminders.

The main thing setting this solution apart from others is the ability to send messages to patients regarding vaccination/upcoming visits/birthdays/out of station messages automatically **without any limit on the number of messages**. This is because your own Android device can be configured to send these automated messages on your behalf and no third-party SMS service is required.

Demo
====
No demo available at this time :(

Steps for installing on new machine
===================================

1. Download both databases - drmahima_com and drmahima_com_db_root

2. Create connect.php in root directory, set parameters according to local settings (ie username and password)

3. Modify doctors table in drmahima_com_db_root and set the correct db_user and db_pass for all entries. This should be the same as the local mysql user and password.

### Staff feedback
Open Feedback from a signed-in staff page. The first visit creates `staff_feedback` in that practice database. If the application lacks CREATE permission, run the CREATE TABLE statement from feedback.php once per practice using an administrator account. Allow SELECT, INSERT and UPDATE. Use PHP mysqli with mysqlnd and fileinfo, upload_max_filesize >= 2M and post_max_size > 2M. Include the table in private backups and apply clinic retention rules to attachments.

Doctors can update statuses and prepare an editable text report to paste into ChatGPT after checking for patient details. Nothing is sent automatically to GitHub or ChatGPT.
