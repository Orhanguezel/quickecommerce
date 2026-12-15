"""Assemble reviewed report markdown into editable narratives and shared tables.
Usage: python3 assemble-report.py PREFIX=/absolute/report.md ...
Only the authoring app's reviewed snapshot and content JSON are written.
"""
from pathlib import Path
import sys,json,re,datetime
app=Path(__file__).resolve().parents[3]
data=json.loads((app/'src/data.json').read_text())
sections=[]
documents=[]
queries={k:v for k,v in data['queries'].items() if k=='competitor_evidence'}
for arg in sys.argv[1:]:
 prefix,path=arg.split('=',1)
 source=Path(path); md=source.read_text()
 chunks=re.split(r'(?=^## )',md,flags=re.M)
 introduction=chunks.pop(0)
 documents.append({'id':prefix,'title':introduction.strip().splitlines()[0].removeprefix('# '),'intro':introduction,'path':str(source)})
 for i,chunk in enumerate(chunks,1):
  title=chunk.splitlines()[0].removeprefix('## ')
  sid=f'{prefix}-section-{i}';qid=f'{prefix}_section_{i}'
  metadata={'label':source.stem+' — '+title,'files':[str(source)],'evidenceFlow':[{'title':'İncelenmiş bölümün aktarımı','detail':'Kaynak markdown bölümündeki bulgular, sınırlamalar ve öneriler korunarak rapora aktarıldı. Bağlantılar ve kaynak dosyaları bölümde belirtilir. Anlatıdaki hipotezler ölçülmüş sonuç değildir.'}],'description':introduction.strip(),'caveats':['Bu sorgu kaynaktaki ilgili inceleme bölümüdür; yeni API ölçümü veya yeni tarama değildir.']}
  queries[qid]={'rows':[{'section':title,'reviewedNarrative':chunk}],'payloadColumns':['reviewedNarrative'],'source':metadata}
  sec={'id':sid,'queryId':qid,'title':title,'markdown':chunk,'document':prefix,'blocks':[]}
  blocks=re.split(r'(^\|[^\n]+\|\n\|[-| :]+\|\n(?:\|[^\n]+\|\n?)+)',chunk,flags=re.M)
  for j,b in enumerate(blocks):
   if not b.strip():continue
   if re.match(r'^\|[^\n]+\|\n\|[-| :]+\|',b):
    lines=b.strip().splitlines();heads=[v.strip() for v in lines[0].strip('|').split('|')]
    cols=[{'field':f'col{k}','label':h} for k,h in enumerate(heads)]
    rows=[{f'col{k}':v.strip().replace('**','').replace('`','') for k,v in enumerate(line.strip('|').split('|'))} for line in lines[2:]]
    tqid=qid+f'_table_{j}';queries[tqid]={'rows':rows,'source':metadata}
    sec['blocks'].append({'type':'table','id':sid+f'-table-{j}','queryId':tqid,'columns':cols})
   else:sec['blocks'].append({'type':'narrative','id':sid+f'-body-{j}','markdown':b})
  sections.append(sec)
data['queries']=queries
data['title']=documents[0]['title']
(app/'src/content/report/documents.json').write_text(json.dumps(documents,ensure_ascii=False,indent=2))
data['generatedAt']=datetime.datetime.now(datetime.timezone.utc).isoformat()
(app/'src/data.json').write_text(json.dumps(data,ensure_ascii=False,indent=2))
(app/'src/content/report/sections.json').write_text(json.dumps(sections,ensure_ascii=False,indent=2))
print(f'{len(sections)} sections, {sum(len([b for b in x["blocks"] if b["type"]=="table"]) for x in sections)} tables')
