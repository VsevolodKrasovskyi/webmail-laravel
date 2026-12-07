# Dovecot posts messages to /learnspam and /learnham when a user moves mail into or out of Junk.
# The controller port is not published to the host, so these private ranges (the compose network) can
# reach it without a password. Do not publish 11334 without setting a password instead.
# Loopback stays allowed, as before.
secure_ip = "127.0.0.1";
secure_ip = "::1";
secure_ip = "10.0.0.0/8";
secure_ip = "172.16.0.0/12";
secure_ip = "192.168.0.0/16";
