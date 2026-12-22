#!/bin/sh
# Source this file before starting PHP-FPM: the Nix wrapper supplies its
# extension scan directory when PHP_INI_SCAN_DIR is unset. Preserve that
# effective directory (or any existing explicit scan path).
pitmetric_php_scan_dir=$(php -r 'echo getenv("PHP_INI_SCAN_DIR") ?: "";') || return 1
case ":$pitmetric_php_scan_dir:" in
    *:/app/bootstrap/operations:*) ;;
    *) pitmetric_php_scan_dir="$pitmetric_php_scan_dir:/app/bootstrap/operations" ;;
esac
export PHP_INI_SCAN_DIR="$pitmetric_php_scan_dir"
unset pitmetric_php_scan_dir
