#!/usr/bin/env python3
"""
Stream Recorder - Fix MP4: makes fragmented MP4 recordings play in every player.

Until 2.3.3 the recorder wrote long recordings as *fragmented* MP4: thousands of small blocks without an overall
index, and a header that says the video is 0 seconds long. Browsers don't mind; MPC-HC and VLC first walk through
every block (a long wait, or only part of the video), and the Windows player shows a wrong length.

This tool turns such a file into a normal MP4, in place: it reads only the block headers (a few MB), adds one complete
index (moov) at the end of the file, makes everything before it one data block (mdat) and labels the file as a normal
MP4 - the same layout ffmpeg writes. The video and sound themselves are not touched or copied, so it takes seconds to
a few minutes even for a 30 GB file, and needs no extra disk space. Everything it changes is noted first in
<file>.fix-undo.json, so --undo puts the file back exactly as it was.

    py fix_mp4.py <file or folder> [...]      fix fragmented MP4s (a folder: every *.mp4 in it and below)
    py fix_mp4.py --check <file or folder>    only say which files need it
    py fix_mp4.py --undo <file>               put a fixed file back as it was

Needs Python 3.8 or newer, nothing else.
"""
import json, os, struct, sys
from array import array

def u8(b, o): return b[o]
def u16(b, o): return struct.unpack_from('>H', b, o)[0]
def u32(b, o): return struct.unpack_from('>I', b, o)[0]
def i32(b, o): return struct.unpack_from('>i', b, o)[0]
def u64(b, o): return struct.unpack_from('>Q', b, o)[0]
def box(t, payload): return struct.pack('>I4s', 8 + len(payload), t) + payload
def fullbox(t, v, f, payload): return box(t, struct.pack('>I', (v << 24) | f) + payload)


def children(b, o, e):
    """(type, start, header length, size) of each box between o and e."""
    while o + 8 <= e:
        s = u32(b, o); t = bytes(b[o + 4:o + 8]); h = 8
        if s == 1: s = u64(b, o + 8); h = 16
        elif s == 0: s = e - o
        if s < h or o + s > e: return
        yield t, o, h, s
        o += s


def top_level(f, size):
    """(type, offset, header length, size) of each top-level box, reading only box headers."""
    o = 0
    while o + 8 <= size:
        f.seek(o); hd = f.read(16)
        if len(hd) < 8: return
        s = u32(hd, 0); t = hd[4:8]; h = 8
        if s == 1: s = u64(hd, 8); h = 16
        elif s == 0: s = size - o
        if s < h: return
        yield t, o, h, s
        o += s


def needs_fix(path):
    with open(path, 'rb') as f:
        size = os.fstat(f.fileno()).st_size
        n = 0
        for t, o, h, s in top_level(f, size):
            if t == b'moof': return True
            n += 1
            if n > 50: break
    return False


class Track:
    def __init__(self, tid):
        self.id = tid
        self.defaults = (1, 0, 0, 0)      # trex: sample description index, duration, size, flags
        self.offsets = array('Q'); self.sizes = array('I'); self.durs = array('I')
        self.ctos = array('i'); self.sync = array('I')
        self.chunks = []                  # (first sample index, sample count, file offset)
        self.has_cto = False


def read_fragments(f, size, tracks, log):
    """Walks every moof and collects the samples of each track: where they are, how big, how long."""
    changes = []        # (offset of the box type, original type) - what gets marked unused
    seen = 0
    for t, o, h, s in top_level(f, size):
        if t in (b'moof', b'mfra', b'sidx', b'styp'):
            changes.append((o + 4, t.decode('latin1')))
        if t != b'moof':
            continue
        f.seek(o); moof = f.read(s)
        for tt, to, th, ts in children(moof, h, s):
            if tt != b'traf': continue
            tf = {}
            base = o            # default-base-is-moof (what ffmpeg writes), and the fallback for the first traf
            tid = None; d = None
            for ct, co, ch, cs in children(moof, to + th, to + ts):
                p = co + ch
                if ct == b'tfhd':
                    fl = u32(moof, p) & 0xFFFFFF; tid = u32(moof, p + 4); q = p + 8
                    d = list(tracks[tid].defaults) if tid in tracks else [1, 0, 0, 0]
                    if fl & 0x01: base = u64(moof, q); q += 8
                    if fl & 0x02: d[0] = u32(moof, q); q += 4
                    if fl & 0x08: d[1] = u32(moof, q); q += 4
                    if fl & 0x10: d[2] = u32(moof, q); q += 4
                    if fl & 0x20: d[3] = u32(moof, q); q += 4
                elif ct == b'trun' and tid in tracks:
                    tr = tracks[tid]
                    v = u8(moof, p); fl = u32(moof, p) & 0xFFFFFF; n = u32(moof, p + 4); q = p + 8
                    data = base
                    if fl & 0x01: data = base + i32(moof, q); q += 4
                    first_flags = None
                    if fl & 0x04: first_flags = u32(moof, q); q += 4
                    start = len(tr.sizes); pos = data
                    for i in range(n):
                        dur = d[1]; sz = d[2]; sf = d[3]; cto = 0
                        if fl & 0x100: dur = u32(moof, q); q += 4
                        if fl & 0x200: sz = u32(moof, q); q += 4
                        if fl & 0x400: sf = u32(moof, q); q += 4
                        elif i == 0 and first_flags is not None: sf = first_flags
                        if fl & 0x800:
                            cto = i32(moof, q) if v == 1 else u32(moof, q); q += 4
                            if cto: tr.has_cto = True
                        tr.offsets.append(pos); tr.sizes.append(sz); tr.durs.append(dur); tr.ctos.append(cto)
                        if not (sf & 0x10000): tr.sync.append(len(tr.sizes))   # 1-based, as stss wants
                        pos += sz
                    if n: tr.chunks.append((start, n, data))
        seen += 1
        if seen % 2000 == 0: log('  read %d blocks (%.0f%%)' % (seen, 100.0 * o / size))
    return changes


def stbl_tables(tr, is_video):
    """The sample tables of a normal MP4 for one track."""
    n = len(tr.sizes)
    # stts: durations, run-length
    runs = []
    for dur in tr.durs:
        if runs and runs[-1][1] == dur: runs[-1][0] += 1
        else: runs.append([1, dur])
    stts = fullbox(b'stts', 0, 0, struct.pack('>I', len(runs)) + b''.join(struct.pack('>II', c, d) for c, d in runs))
    out = [stts]
    if tr.has_cto:
        cr = []
        for c in tr.ctos:
            if cr and cr[-1][1] == c: cr[-1][0] += 1
            else: cr.append([1, c])
        neg = any(c < 0 for _, c in cr)
        out.append(fullbox(b'ctts', 1 if neg else 0, 0, struct.pack('>I', len(cr)) + b''.join(
            struct.pack('>Ii' if neg else '>II', c, d) for c, d in cr)))
    # stsc: samples per chunk (run-length over chunks)
    sc = []
    for k, (start, cnt, off) in enumerate(tr.chunks):
        if not sc or sc[-1][1] != cnt: sc.append((k + 1, cnt))
    out.append(fullbox(b'stsc', 0, 0, struct.pack('>I', len(sc)) + b''.join(struct.pack('>III', k, c, 1) for k, c in sc)))
    sizes = array('I', tr.sizes)
    if sys.byteorder == 'little': sizes.byteswap()
    out.append(fullbox(b'stsz', 0, 0, struct.pack('>II', 0, n) + sizes.tobytes()))
    offs = array('Q', (c[2] for c in tr.chunks))
    if max(offs or [0]) < 2 ** 32:
        o32 = array('I', offs)
        if sys.byteorder == 'little': o32.byteswap()
        out.append(fullbox(b'stco', 0, 0, struct.pack('>I', len(o32)) + o32.tobytes()))
    else:
        if sys.byteorder == 'little': offs.byteswap()
        out.append(fullbox(b'co64', 0, 0, struct.pack('>I', len(tr.chunks)) + offs.tobytes()))
    return out


def stss_box(tr):
    s = array('I', tr.sync)
    if sys.byteorder == 'little': s.byteswap()
    return fullbox(b'stss', 0, 0, struct.pack('>I', len(tr.sync)) + s.tobytes())


def rebuild_moov(moov, tracks):
    """The old (empty) moov with filled sample tables, real durations and no mvex (which marks a file fragmented)."""
    mvhd_ts = 1000
    for t, o, h, s in children(moov, 8, len(moov)):
        if t == b'mvhd': mvhd_ts = u32(moov, o + h + (20 if moov[o + h] == 1 else 12))
    total = 0
    parts = []
    for t, o, h, s in children(moov, 8, len(moov)):
        if t == b'mvex': continue
        if t != b'trak': parts.append([t, bytes(moov[o:o + s])]); continue
        trak = moov[o:o + s]
        tid = None; handler = None; media_ts = 1
        for t2, o2, h2, s2 in children(trak, 8, len(trak)):
            if t2 == b'tkhd': tid = u32(trak, o2 + h2 + (20 if trak[o2 + h2] == 1 else 12))
            if t2 == b'mdia':
                for t3, o3, h3, s3 in children(trak, o2 + h2, o2 + s2):
                    if t3 == b'mdhd': media_ts = u32(trak, o3 + h3 + (20 if trak[o3 + h3] == 1 else 12))
                    if t3 == b'hdlr': handler = bytes(trak[o3 + h3 + 8:o3 + h3 + 12])
        tr = tracks.get(tid)
        if tr is None or not len(tr.sizes): continue        # a track without samples is left out
        media_dur = sum(tr.durs)
        movie_dur = media_dur * mvhd_ts // media_ts
        total = max(total, movie_dur)
        parts.append([b'trak', build_trak(trak, tr, handler == b'vide', media_dur, movie_dur)])
    out = b''
    for t, data in parts:
        if t == b'mvhd': data = set_duration(data, total)
        out += data
    return box(b'moov', out)


def set_duration(b, dur):
    """mvhd / tkhd / mdhd with a new duration (always written as version 1, 64-bit)."""
    b = bytearray(b); h = 8; v = b[h]
    t = bytes(b[4:8])
    if t == b'tkhd':
        if v == 1: struct.pack_into('>Q', b, h + 28, dur); return bytes(b)
        if dur < 2 ** 32: struct.pack_into('>I', b, h + 20, dur); return bytes(b)
        # version 0 -> 1: times become 64-bit
        cr, md, tid, _r, _d = struct.unpack_from('>IIIII', b, h + 4)
        rest = bytes(b[h + 24:])
        return fullbox(b'tkhd', 1, u32(b, h) & 0xFFFFFF, struct.pack('>QQIIQ', cr, md, tid, 0, dur) + rest)
    off = h + (20 if v == 1 else 12)   # mvhd/mdhd: version, flags, created, modified, timescale, duration
    if v == 1: struct.pack_into('>Q', b, off + 4, dur); return bytes(b)
    if dur < 2 ** 32: struct.pack_into('>I', b, off + 4, dur); return bytes(b)
    cr, md, ts = struct.unpack_from('>III', b, h + 4)
    rest = bytes(b[h + 20:])
    return fullbox(t, 1, u32(b, h) & 0xFFFFFF, struct.pack('>QQIQ', cr, md, ts, dur) + rest)


def build_trak(trak, tr, is_video, media_dur, movie_dur):
    out = b''
    for t, o, h, s in children(trak, 8, len(trak)):
        data = bytes(trak[o:o + s])
        if t == b'tkhd': data = set_duration(data, movie_dur)
        elif t == b'edts': data = fix_edts(trak, o, h, s, movie_dur)
        elif t == b'mdia': data = build_container(trak, o, h, s, tr, is_video, media_dur)
        out += data
    return box(b'trak', out)


def fix_edts(trak, o, h, s, movie_dur):
    """An edit list whose last entry has duration 0 ("to the end", as fragmented files have) gets the real length."""
    for t, eo, eh, es in children(trak, o + h, o + s):
        if t != b'elst': continue
        v = trak[eo + eh]; n = u32(trak, eo + eh + 4); q = eo + eh + 8; ents = []
        for i in range(n):
            if v == 1: ents.append([u64(trak, q), struct.unpack_from('>q', trak, q + 8)[0], u32(trak, q + 16)]); q += 20
            else: ents.append([u32(trak, q), i32(trak, q + 4), u32(trak, q + 8)]); q += 12
        used = sum(e[0] for e in ents if e[0])
        for e in ents:
            if e[0] == 0 and e[1] >= 0: e[0] = max(0, movie_dur - used)
        if all(a < 2 ** 32 and -2 ** 31 <= m < 2 ** 31 for a, m, _r in ents):    # version 0, as ffmpeg writes it
            body = struct.pack('>I', len(ents)) + b''.join(struct.pack('>IiI', a, m, r) for a, m, r in ents)
            return box(b'edts', fullbox(b'elst', 0, 0, body))
        body = struct.pack('>I', len(ents)) + b''.join(struct.pack('>QqI', a, m, r) for a, m, r in ents)
        return box(b'edts', fullbox(b'elst', 1, 0, body))
    return bytes(trak[o:o + s])


def build_container(b, o, h, s, tr, is_video, media_dur):
    """mdia / minf / stbl, recursively, with mdhd's duration and new sample tables."""
    t = bytes(b[o + 4:o + 8])
    out = b''
    if t == b'stbl':
        keep = {ct: bytes(b[co:co + cs]) for ct, co, ch, cs in children(b, o + h, o + s) if ct in (b'stsd', b'sgpd', b'sbgp')}
        tables = {x[4:8]: x for x in stbl_tables(tr, is_video)}
        if is_video and len(tr.sync) < len(tr.sizes): tables[b'stss'] = stss_box(tr)   # which samples are keyframes
        # In the order ffmpeg writes them: some players expect it.
        order = [keep.get(b'stsd', b''), tables.get(b'stts', b''), tables.get(b'stss', b''), tables.get(b'ctts', b''),
                 tables.get(b'stsc', b''), tables.get(b'stsz', b''), tables.get(b'stco', b'') or tables.get(b'co64', b''),
                 keep.get(b'sgpd', b''), keep.get(b'sbgp', b'')]
        return box(b'stbl', b''.join(order))
    for ct, co, ch, cs in children(b, o + h, o + s):
        if ct == b'mdhd': out += set_duration(bytes(b[co:co + cs]), media_dur)
        elif ct in (b'minf', b'stbl'): out += build_container(b, co, ch, cs, tr, is_video, media_dur)
        else: out += bytes(b[co:co + cs])
    return box(t, out)


FRAGMENT_BRANDS = (b'iso5', b'iso6', b'iso8', b'dash', b'cmfc', b'cmf2', b'msdh', b'msix', b'frag')
NORMAL_BRANDS = (b'isom', b'iso2', b'avc1', b'mp41')
FORMAT = 2   # version of what this tool writes (1 = 2.3.3: free boxes and the fragmented brands left in place)


def normal_ftyp(ftyp):
    """The same ftyp with the brands of a normal MP4 (Windows reads iso5/iso6 as "fragmented")."""
    b = bytearray(ftyp)
    if bytes(b[8:12]) in FRAGMENT_BRANDS or bytes(b[8:12]) == b'isom': b[8:12] = b'isom'
    k = 0
    for o in range(16, len(b) - 3, 4):
        b[o:o + 4] = NORMAL_BRANDS[k] if k < len(NORMAL_BRANDS) else NORMAL_BRANDS[0]
        k += 1
    return bytes(b)


def fix(path, log):
    undo = path + '.fix-undo.json'
    if os.path.exists(undo):
        u = json.load(open(undo))
        if u.get('format') == FORMAT:
            log('%s: already fixed - skipped' % path); return 'skipped'
        log('%s: fixed by an earlier version of this tool - putting it back first' % path)
        undo_fix(path, log)
    if not needs_fix(path):
        log('%s: not fragmented - nothing to do' % path); return 'ok'
    size = os.path.getsize(path)
    with open(path, 'rb') as f:
        ftyp = None; moov = None; moov_at = None
        for t, o, h, s in top_level(f, size):
            if t == b'ftyp' and o == 0 and s <= 64: f.seek(0); ftyp = f.read(s)
            if t == b'moov':
                f.seek(o); moov = bytearray(f.read(s)); moov_at = o
                if h == 16: raise ValueError('unsupported 64-bit moov header')
                break
        if moov is None or ftyp is None: raise ValueError('no ftyp or moov box at the start')
        if len(moov) < 16: raise ValueError('moov too small')
        tracks = {}
        for t, o, h, s in children(moov, 8, len(moov)):
            if t == b'trak':
                for t2, o2, h2, s2 in children(moov, o + h, o + s):
                    if t2 == b'tkhd': tid = u32(moov, o2 + h2 + (20 if moov[o2 + h2] == 1 else 12)); tracks[tid] = Track(tid)
            if t == b'mvex':
                for t2, o2, h2, s2 in children(moov, o + h, o + s):
                    if t2 == b'trex':
                        p = o2 + h2; tid = u32(moov, p + 4)
                        if tid in tracks: tracks[tid].defaults = (u32(moov, p + 8), u32(moov, p + 12), u32(moov, p + 16), u32(moov, p + 20))
        log('%s: reading the block headers…' % os.path.basename(path))
        blocks = read_fragments(f, size, tracks, log)
    newmoov = rebuild_moov(moov, tracks)
    # The new layout, like a normal ffmpeg MP4: ftyp, one mdat from the old moov up to the new one, moov at the end.
    mdat_head = struct.pack('>I4sQ', 1, b'mdat', size - moov_at)        # 64-bit size: everything up to the new moov
    new_ftyp = normal_ftyp(ftyp)
    # Undo notes first, then the changes: an interruption can always be undone.
    with open(undo, 'w') as u:
        json.dump({'format': FORMAT, 'size': size, 'made_by': 'Stream Recorder fix_mp4.py',
                   'bytes': [[0, ftyp.hex()], [moov_at, bytes(moov[:16]).hex()]]}, u)
        u.flush(); os.fsync(u.fileno())
    with open(path, 'r+b') as f:
        f.seek(size); f.write(newmoov)
        f.seek(moov_at); f.write(mdat_head)
        f.seek(0); f.write(new_ftyp)
        f.flush(); os.fsync(f.fileno())
    log('%s: fixed - %d blocks made into one, index of %.1f MB added' % (os.path.basename(path), len(blocks), len(newmoov) / 1048576))
    return 'fixed'


def undo_fix(path, log):
    undo = path + '.fix-undo.json'
    if not os.path.exists(undo): log('%s: no undo file - nothing to undo' % path); return
    u = json.load(open(undo))
    with open(path, 'r+b') as f:
        for off, t in u.get('types', []): f.seek(off); f.write(t.encode('latin1'))      # written by version 1
        for off, hx in u.get('bytes', []): f.seek(off); f.write(bytes.fromhex(hx))
        f.truncate(u['size'])
    os.remove(undo)
    log('%s: put back as it was' % path)


def files_in(args):
    for a in args:
        if os.path.isdir(a):
            for root, _d, fs in os.walk(a):
                for n in sorted(fs):
                    if n.lower().endswith('.mp4') and '.part' not in n.lower(): yield os.path.join(root, n)
        elif os.path.isfile(a): yield a
        else: print('Not found: %s' % a)


def main(argv):
    log = lambda m: print(m, flush=True)
    if not argv or argv[0] in ('-h', '--help'): print(__doc__); return 0
    if argv[0] == '--undo':
        for p in files_in(argv[1:]): undo_fix(p, log)
        return 0
    if argv[0] == '--check':
        for p in files_in(argv[1:]):
            log('%s: %s' % (p, 'fragmented - needs fixing' if needs_fix(p) and not os.path.exists(p + '.fix-undo.json') else 'fine'))
        return 0
    failed = 0
    for p in files_in(argv):
        try: fix(p, log)
        except Exception as e:
            failed += 1; log('%s: could not fix it (%s) - the file is unchanged' % (p, e))
    return 1 if failed else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
