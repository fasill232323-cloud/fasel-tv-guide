import json,xml.etree.ElementTree as E
from pathlib import Path
from datetime import datetime
p=Path('data')
d=json.loads((p/'schedule.json').read_text())
root=E.Element('tv',{'generator-info-name':'Fasel JSON'})
seen=set()
for c in d['channels']:
 E.SubElement(E.SubElement(root,'channel',id=c['id']),'display-name').text=c['name']
for c in d['channels']:
 for day in c['dates'].values():
  for r in day:
   k=(c['id'],r['start'])
   if k in seen:continue
   seen.add(k)
   attrs={'channel':c['id'],'start':datetime.fromisoformat(r['start']).strftime('%Y%m%d%H%M%S %z')}
   if r.get('end'):attrs['stop']=datetime.fromisoformat(r['end']).strftime('%Y%m%d%H%M%S %z')
   q=E.SubElement(root,'programme',attrs)
   E.SubElement(q,'title').text=r['title']
   if r.get('description'):E.SubElement(q,'desc').text=r['description']
   for cat in r.get('categories',[]):E.SubElement(q,'category').text=cat
assert seen
E.ElementTree(root).write(p/'schedule.xml',encoding='utf-8',xml_declaration=True)
print('XMLTV exported',len(seen))
