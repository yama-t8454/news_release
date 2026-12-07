"""Kill an isolated publisher after each disk mutation and test rollback."""
import os, shutil, subprocess, tempfile, pathlib, sys
source = pathlib.Path('/app')
points = [
    "atomicWrite($journal, json_encode($record, JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));",
    "$movedOld = true;",
    "if (!rename($stage, $target))",
    "replaceTopFile($topPath, $newTop, $topMode); $topChanged = true;",
    "atomicWrite($snapshotFile, $newSnapshot);",
]
for i, point in enumerate(points + [p for n,p in enumerate(points) if n != 1]):
    first_publication = i >= len(points)
    with tempfile.TemporaryDirectory(prefix='cms-crash-') as tmp:
        root=pathlib.Path(tmp); app=root/'app'; data=root/'data'; web=root/'web';
        app.mkdir(); data.mkdir(); web.mkdir()
        for directory in ['cms-core','core']:
            shutil.copytree(source/directory, app/directory)
        env=os.environ.copy(); env.update(CMS_DATA_DIR=str(data), CMS_UPDATE_TOP='1', TEST_ROOT=str(app), TEST_PUBLIC=str(web))
        subprocess.run(['php',str(source/'tests/crash-worker.php'),'init-first' if first_publication else 'init'],env=env,check=True)
        old_top=(web/'index.html').read_bytes(); old_page=(web/'news'/('a'*32+'.html')).read_bytes() if not first_publication else None; old_data=(data/'published.json').read_bytes() if not first_publication else None
        path=app/'cms-core/publish.php'; text=path.read_text()
        if point.startswith('if (!rename($stage'):
            # Stop immediately after switching the new directory.
            marker='''            try {
                if ($newTop !== null)'''
            assert marker in text; text=text.replace(marker, "            posix_kill(getmypid(), 9);\n"+marker,1)
        else:
            assert text.count(point)==1, point; text=text.replace(point,point+' posix_kill(getmypid(), 9);',1)
        path.write_text(text)
        proc=subprocess.run(['php',str(source/'tests/crash-worker.php'),'publish'],env=env)
        if proc.returncode != -9: raise RuntimeError(f'point {i}: expected SIGKILL, got {proc.returncode}')
        shutil.copyfile(source/'cms-core/publish.php',path)
        subprocess.run(['php',str(app/'cms-core/recover.php'),str(web)],env=env,check=True)
        page=(web/'news'/('a'*32+'.html')); snapshot=(data/'published.json')
        if (web/'index.html').read_bytes()!=old_top or (page.read_bytes() if page.exists() else None)!=old_page or (snapshot.read_bytes() if snapshot.exists() else None)!=old_data or (data/'publication-pending.json').exists():
            raise RuntimeError(f'point {i}: rollback mismatch')
        print(f'crash point {i+1} recovered')
