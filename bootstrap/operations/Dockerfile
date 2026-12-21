FROM ubuntu:24.04

# Dedicated backup runner; no changes to the Laravel/Nixpacks image.
RUN apt-get update \
    && apt-get install -y --no-install-recommends python3 mysql-client ca-certificates curl bzip2 \
    && curl --fail --location --retry 3 -o /tmp/restic.bz2 https://github.com/restic/restic/releases/download/v0.20.0/restic_0.20.0_linux_amd64.bz2 \
    && echo '0ccd9fa7885074a24603b051e01bf9bd8b5e45d6a1791e9d9887e9e9372107f7  /tmp/restic.bz2' | sha256sum --check \
    && bunzip2 -c /tmp/restic.bz2 > /usr/local/bin/restic \
    && chmod 755 /usr/local/bin/restic \
    && rm -f /tmp/restic.bz2 \
    && apt-get purge -y --auto-remove curl bzip2 \
    && rm -rf /var/lib/apt/lists/*

COPY backup.py /usr/local/bin/pitmetric-backup.py
COPY backup_portal.py /usr/local/bin/backup_portal.py
ENTRYPOINT ["python3", "-B", "/usr/local/bin/pitmetric-backup.py"]
CMD ["backup"]
