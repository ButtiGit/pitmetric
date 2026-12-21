import assert from 'node:assert/strict';
import { mkdtemp, mkdir, writeFile, chmod, stat, readFile, symlink, link, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { repairBackupExchange } from '../../bootstrap/operations/backup-exchange-permissions.mjs';

const mode = async path => (await stat(path)).mode & 0o777;
const mount = path => '42 1 0:42 / ' + path + ' rw - ext4 /dev/test rw';
const owner = { uid: process.getuid(), gid: process.getgid() };

test('repairs only the mounted exchange and existing files on every redeploy', async t => {
    const work = await mkdtemp(join(tmpdir(), 'pitmetric-permissions-'));
    t.after(() => rm(work, { recursive: true, force: true }));
    const directory = join(work, 'exchange');
    const unrelated = join(work, 'ordinary-storage');
    await mkdir(directory, { mode: 0o777 });
    await mkdir(unrelated, { mode: 0o755 });
    const archive = join(directory, 'archive-verified.tar');
    await writeFile(archive, 'encrypted fixture');
    const options = { directory, mountInfo: mount(directory), ...owner };

    for (let deploy = 0; deploy < 2; deploy++) {
        await chmod(directory, 0o777);
        await chmod(archive, 0o666);
        assert.equal(await repairBackupExchange(options), 'ready');
        assert.equal(await mode(directory), 0o700);
        assert.equal(await mode(archive), 0o600);
        assert.equal(await readFile(archive, 'utf8'), 'encrypted fixture');
        assert.equal(await mode(unrelated), 0o755);
    }
});

test('rejects missing and nested mounts without creating or changing files', async t => {
    const directory = await mkdtemp(join(tmpdir(), 'pitmetric-unmounted-'));
    t.after(() => rm(directory, { recursive: true, force: true }));
    await chmod(directory, 0o755);
    assert.equal(await repairBackupExchange({ directory, mountInfo: mount('/unrelated'), ...owner }), 'not-mounted');
    assert.equal(await repairBackupExchange({ directory, mountInfo: mount(directory) + '\n' + mount(directory + '/nested'), ...owner }), 'not-mounted');
    assert.equal(await repairBackupExchange({ directory: directory + '/missing', mountInfo: '', ...owner }), 'not-mounted');
    assert.equal(await mode(directory), 0o755);
});

test('never follows symbolic links or modifies hardlinked files or nested directories', async t => {
    const work = await mkdtemp(join(tmpdir(), 'pitmetric-unsafe-'));
    t.after(() => rm(work, { recursive: true, force: true }));
    const directory = join(work, 'exchange');
    const outside = join(work, 'outside.txt');
    await mkdir(directory);
    await writeFile(outside, 'outside');
    await chmod(outside, 0o644);
    await symlink(outside, join(directory, 'catalog.json'));
    await link(outside, join(directory, 'archive-linked.tar'));
    const nested = join(directory, 'nested');
    await mkdir(nested, { mode: 0o755 });
    assert.equal(await repairBackupExchange({ directory, mountInfo: mount(directory), ...owner }), 'ready-with-skipped-entries');
    assert.equal(await mode(outside), 0o644);
    assert.equal(await mode(nested), 0o755);
    assert.equal(await readFile(outside, 'utf8'), 'outside');

    const symlinkRoot = join(work, 'symlink-root');
    await symlink(directory, symlinkRoot);
    assert.equal(await repairBackupExchange({ directory: symlinkRoot, mountInfo: mount(symlinkRoot), ...owner }), 'unsafe-path');
});
