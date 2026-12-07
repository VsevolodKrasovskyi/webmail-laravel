#!/bin/sh
# Reads the raw message on stdin and gives it to the rspamd controller (reachable on the compose network only).
exec curl -sS --fail --max-time 15 -X POST --data-binary @- http://rspamd:11334/learnspam
