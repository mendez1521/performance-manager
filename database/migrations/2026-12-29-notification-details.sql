-- Allow detailed notices and the acting user's name to be stored without truncation.
ALTER TABLE notifications MODIFY COLUMN body TEXT NULL;
