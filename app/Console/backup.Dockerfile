FROM ubuntu:24.04

RUN apt-get update \
    && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
        ca-certificates mysql-client python3 restic \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /opt/pitmetric
COPY pitmetric_backup.py backup.py

ENV HOME=/tmp
USER 65534:65534
CMD ["sleep", "infinity"]
