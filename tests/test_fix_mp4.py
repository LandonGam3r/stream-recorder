"""pc-tools/fix-mp4: a fragmented MP4 gets a normal index in place, with identical video and sound, and --undo
puts the file back byte for byte. Needs ffmpeg; skipped without it."""
import hashlib, os, shutil, subprocess, sys, tempfile, unittest

HERE = os.path.dirname(os.path.abspath(__file__))
TOOL = os.path.join(HERE, '..', 'pc-tools', 'fix-mp4', 'fix_mp4.py')
FF = shutil.which('ffmpeg')


def packets(path):
    out = subprocess.run([FF, '-v', 'error', '-i', path, '-map', '0', '-c', 'copy', '-f', 'framemd5', '-'],
                         capture_output=True, text=True, check=True).stdout
    # dts, pts, size and content of every packet (a fragmented file's first packets can store another duration)
    return [l.split(',')[:3] + l.split(',')[4:] for l in out.splitlines() if not l.startswith('#')]


def md5(path):
    return hashlib.md5(open(path, 'rb').read()).hexdigest()


@unittest.skipUnless(FF, 'ffmpeg not installed')
class FixMp4(unittest.TestCase):
    def test_fix_and_undo(self):
        d = tempfile.mkdtemp()
        src = os.path.join(d, 'video.mp4')
        subprocess.run([FF, '-v', 'error', '-y', '-f', 'lavfi', '-i', 'testsrc=size=160x90:rate=30', '-f', 'lavfi',
                        '-i', 'sine=sample_rate=48000', '-t', '30', '-c:v', 'libx264', '-bf', '3', '-g', '60', '-c:a', 'aac',
                        '-movflags', '+frag_keyframe+empty_moov+default_base_moof', src], check=True)
        before, h = packets(src), md5(src)
        run = lambda *a: subprocess.run([sys.executable, TOOL] + list(a), capture_output=True, text=True)
        self.assertIn('needs fixing', run('--check', d).stdout)
        r = run(d)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertIn('fine', run('--check', src).stdout)
        self.assertEqual(packets(src), before)
        # The layout of a normal ffmpeg MP4: ftyp (labelled as a normal MP4, not iso5/iso6), one mdat, moov.
        data = open(src, 'rb').read()
        top, o = [], 0
        while o + 8 <= len(data):
            size = int.from_bytes(data[o:o + 4], 'big'); kind = data[o + 4:o + 8]
            if size == 1: size = int.from_bytes(data[o + 8:o + 16], 'big')
            top.append(kind); o += size
        self.assertEqual(top, [b'ftyp', b'mdat', b'moov'])
        self.assertEqual(data[8:12], b'isom')
        self.assertNotIn(b'iso6', data[:40])
        if shutil.which('ffprobe'):                       # the frame count is known now: 30 s at 30 fps
            probe = subprocess.run([shutil.which('ffprobe'), '-v', 'error', '-select_streams', 'v', '-show_entries',
                                    'stream=nb_frames', '-of', 'csv=p=0', src], capture_output=True, text=True).stdout
            self.assertEqual(probe.split()[0], '900')
        run('--undo', src)
        self.assertEqual(md5(src), h)                     # exactly the original again
        shutil.rmtree(d)


if __name__ == '__main__':
    unittest.main()
