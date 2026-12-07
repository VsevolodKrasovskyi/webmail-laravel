require ["vnd.dovecot.pipe", "copy", "imapsieve"];

pipe :copy :try "rspamd-learn-spam.sh";
