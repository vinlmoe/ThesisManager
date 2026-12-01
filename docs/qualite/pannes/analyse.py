import json,sys,collections
ops=collections.OrderedDict(); out={}
for l in open(sys.argv[1]):
    r=json.loads(l)
    if 'outcome' in r: out[r['tag']]=r['outcome']; continue
    ops.setdefault(r['tag'],[]).append(r)
agg=collections.defaultdict(lambda: {'n':0,'notx':collections.Counter(),'mixed':0,'multi':0,'maxw':0})
oc=collections.Counter()
for t,o in out.items(): oc[(t.split('#')[0],o)]+=1
for tag,ws in ops.items():
    name=tag.split('#')[0]; a=agg[name]; a['n']+=1; a['maxw']=max(a['maxw'],len(ws))
    notx=[w for w in ws if not w['tx']]
    # nombre de "segments" atomiques : chaque écriture hors tx = 1 segment ; les écritures tx contiguës = 1
    seg=0; prev=None
    for w in ws:
        if not w['tx'] or prev!=1: seg+=1
        prev=w['tx']
    if seg>1: a['multi']+=1
    for w in notx: a['notx'][w['verb']+' '+w['table']]+=1
for name,a in sorted(agg.items()):
    print(f"{name}: {a['n']} traces, max {a['maxw']} écritures, {a['multi']} en plusieurs segments ; hors tx: {dict(a['notx'].most_common(8))}")
print({k:v for k,v in sorted(oc.items())})
