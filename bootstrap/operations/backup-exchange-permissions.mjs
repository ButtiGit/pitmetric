import { execFileSync } from 'node:child_process';
import { constants } from 'node:fs';
import { lstat, open, readFile, readdir, realpath } from 'node:fs/promises';
import { join } from 'node:path';

export const DEFAULT_EXCHANGE = '/app/storage/backup-exchange';

function dedicatedMount(mountInfo, directory) {
    const mounts = mountInfo.split('\n').map(line => line.split(' ')[4]);
    return mounts.includes(directory) && !mounts.some(mount => mount?.startsWith(directory + '/'));
}

async function restrict(handle, stat, uid, gid, mode) {
    if ((stat.mode & 0o7777) !== mode) {
        await handle.chmod(mode);
    }
    if (stat.uid !== uid || stat.gid !== gid) {
        await handle.chown(uid, gid);
    }
}

// Only the dedicated, flat exchange mount may be repaired. Never create it,
// recurse into nested mounts, follow symlinks, or chmod a multiply linked file.
export async function repairBackupExchange({ directory, mountInfo, uid, gid }) {
    if (!dedicatedMount(mountInfo, directory)) {
        return 'not-mounted';
    }
    if (!(await lstat(directory)).isDirectory() || await realpath(directory) !== directory) {
        return 'unsafe-path';
    }
    const root = await open(directory, constants.O_RDONLY | constants.O_DIRECTORY | constants.O_NOFOLLOW);
    try {
        await restrict(root, await root.stat(), uid, gid, 0o700);

        let skipped = false;
        for (const entry of await readdir(directory, { withFileTypes: true })) {
            if (!entry.isFile()) {
                skipped = true;
                continue;
            }
            const path = join(directory, entry.name);
            let handle;
            try {
                const before = await lstat(path);
                if (!before.isFile() || before.nlink !== 1) {
                    skipped = true;
                    continue;
                }
                handle = await open(path, constants.O_RDONLY | constants.O_NOFOLLOW | constants.O_NONBLOCK);
                const stat = await handle.stat();
                if (!stat.isFile() || stat.nlink !== 1 || stat.dev !== before.dev || stat.ino !== before.ino) {
                    skipped = true;
                    continue;
                }
                await restrict(handle, stat, uid, gid, 0o600);
            } catch (error) {
                // A concurrent backup runner may atomically replace metadata.
                if (error.code !== 'ENOENT' && error.code !== 'ELOOP') {
                    throw error;
                }
            } finally {
                await handle?.close();
            }
        }
        return skipped ? 'ready-with-skipped-entries' : 'ready';
    } finally {
        await root.close();
    }
}

export async function prepareBackupExchange() {
    const directory = process.env.PITMETRIC_BACKUP_EXCHANGE || DEFAULT_EXCHANGE;
    if (directory !== DEFAULT_EXCHANGE) {
        return 'custom-path';
    }
    const mountInfo = await readFile('/proc/self/mountinfo', 'utf8');
    const uid = Number(execFileSync('id', ['-u', 'nobody'], { encoding: 'utf8' }).trim());
    const gid = Number(execFileSync('id', ['-g', 'nobody'], { encoding: 'utf8' }).trim());
    return repairBackupExchange({ directory, mountInfo, uid, gid });
}
