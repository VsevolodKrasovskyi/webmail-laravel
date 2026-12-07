require ["vnd.dovecot.pipe", "copy", "imapsieve", "environment", "variables"];

# Deleting spam is not a statement that it was not spam.
if environment :matches "imap.mailbox" "*" {
    set "mailbox" "${1}";
}

if string "${mailbox}" "Trash" {
    stop;
}

pipe :copy :try "rspamd-learn-ham.sh";
