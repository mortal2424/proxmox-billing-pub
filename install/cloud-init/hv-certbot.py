#!/opt/hv-selectel/bin/python
"""Keep ACME traffic on IPv4 even when the host has a broken IPv6 route."""
import socket
import sys
import urllib3.util.connection
from certbot.main import main

urllib3.util.connection.allowed_gai_family = lambda: socket.AF_INET
sys.exit(main())
