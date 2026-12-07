require ["fileinto", "mailbox"];

if header :contains "X-Spam-Flag" "YES" {
    fileinto :create "Junk";
    # Spam does not go through the user's own filters.
    stop;
}
