import json,gzip,io,urllib.request,xml.etree.ElementTree as E,re,os
from pathlib import Path
from datetime import datetime,timedelta,timezone
from collections import defaultdict
from zoneinfo import ZoneInfo
R=Path(__file__).resolve().parents[1]
def read(p):return json.loads((R/p).read_text())
cfg=read('config/channels.json'); trans=read('config/translations.json')
tz=ZoneInfo('Asia/Riyadh');now=datetime.now(tz);lo=now.replace(hour=0,minute=0,second=0,microsecond=0);hi=lo+timedelta(days=7)
def dt(s):return datetime.strptime(s,'%Y%m%d%H%M%S %z').astimezone(tz)
def txt(p,t):return p.findtext(t+"[@lang='ar']") or p.findtext(t) or ''
def cid(s):return cfg['aliases'].get(s,s.split('@')[0])
channels={}; rows=defaultdict(list)
for source in read('config/sources.json'):
 try:
  with urllib.request.urlopen(source['url'],timeout=45) as f:b=f.read(40000001)
  if len(b)>40000000:raise ValueError('size')
  if b[:2]==bytes([31,139]):
   with gzip.GzipFile(fileobj=io.BytesIO(b)) as f:b=f.read(150000001)
  if len(b)>150000000:raise ValueError('size')
  root=E.fromstring(b);mapping={}
  for c in root.findall('channel'):
   raw=c.get('id');i=cid(raw);country=i.rsplit('.',1)[-1]
   if i in cfg['exclude'] or (country not in cfg['countries'] and i not in cfg['include']):continue
   mapping[raw]=i
   name=txt(c,'display-name') or i
   group='MBC' if i.lower().startswith('mbc') else 'روتانا' if i.lower().startswith('rotana') else country
   channels.setdefault(i,dict(id=i,name=name,group=group,country=country,dates={}))
  for p in root.findall('programme'):
   i=mapping.get(p.get('channel'))
   if not i:continue
   try:s=dt(p.get('start'));e=dt(p.get('stop')) if p.get('stop') else None
   except (ValueError,TypeError):continue
   if s>=hi or (e and (e<=lo or e<=s)) or (not e and s<lo):continue
   title=txt(p,'title').strip()
   if not title or title.casefold() in ('no epg','unknown','no information','tba'):continue
   if any(s==a or (b and a<=s<b) or (e and s<=a<e) for a,b,_ in rows[i]):continue
   row=dict(title=trans.get(title.casefold(),title),original_title=title,description=txt(p,'desc')[:1000],categories=[x.text for x in p.findall('category') if x.text],start=s.isoformat(),end=e.isoformat() if e else None,source=source['id'])
   rows[i].append((s,e,row))
  print(source['id'],len(mapping))
 except Exception as ex:print(source['id'],str(ex))
total=sum(map(len,rows.values()))
if not total:raise RuntimeError('No valid schedules; previous file preserved')
for i,items in rows.items():
 for s,e,row in sorted(items,key=lambda x:x[0]):
  d=max(s.date(),lo.date());last=min((e-timedelta(microseconds=1)).date() if e else s.date(),(hi-timedelta(days=1)).date())
  while d<=last:
   channels[i]['dates'].setdefault(d.isoformat(),[]).append(row);d+=timedelta(days=1)
out=dict(timezone='Asia/Riyadh',generated_at=now.isoformat(),total_programmes=total,channels=list(channels.values()))
p=R/'data/schedule.json';p.parent.mkdir(exist_ok=True);tmp=p.with_suffix('.tmp');tmp.write_text(json.dumps(out,ensure_ascii=False,separators=(',',':')));os.replace(tmp,p)
print('TOTAL',total,'ACTIVE',len(rows))
