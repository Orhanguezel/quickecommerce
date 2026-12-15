import requests,json,time,collections,xml.etree.ElementTree as ET
from pathlib import Path
from bs4 import BeautifulSoup
from concurrent.futures import ThreadPoolExecutor
from urllib.parse import urljoin,urlparse
P=Path(__file__).parent
xml=(P/'sitemap.txt').read_text(); root=ET.fromstring(xml)
urls=[e.text for e in root.iter() if e.tag.endswith('}loc')]
(P/'sitemap-urls.json').write_text(json.dumps(urls,indent=2))
print('SITEMAP URLS',len(urls),collections.Counter('product' if '/urun/' in u else 'category' if '/kategori/' in u else 'blog' if '/blog/' in u else 'other' for u in urls),flush=True)
# all nonproducts, deterministic evenly-spaced 36-product sample
products=[u for u in urls if '/urun/' in u]
products=json.loads((P/'product-urls.json').read_text())
selected=products[::max(1,len(products)//50)][:50]
selected+=['https://sportoonline.com','http://sportoonline.com','https://www.sportoonline.com','https://sportoonline.com/tr/bu-sayfa-yok-audit-20260929','https://sportoonline.com/tr/urun/bu-urun-yok-audit-20260929','https://sportoonline.com/tr/ara?q=protein','https://sportoonline.com/tr/urunler?page=2','https://sportoonline.com/tr/kategori/proteinler?page=2','https://sportoonline.com/llms.txt','https://sportoonline.com/sitemap_index.xml']
def check(pair):
 i,u=pair
 try:
  t=time.time(); r=requests.get(u,timeout=35); elapsed=round(time.time()-t,3); s=BeautifulSoup(r.text,'html.parser')
  (P/f'product-{i:03d}.html').write_text(r.text)
  ld=[]
  for x in s.select('script[type="application/ld+json"]'):
   try:ld.append(json.loads(x.string or x.get_text()))
   except Exception:ld.append({'INVALID':x.get_text()[:100]})
  title=s.title.get_text(' ',strip=True) if s.title else ''
  meta={x.get('name',x.get('property','')):x.get('content','') for x in s.select('meta')}
  canonical=[x.get('href') for x in s.select('link[rel="canonical"]')]
  links=sorted(set(urljoin(r.url,a.get('href')) for a in s.select('a[href]')))
  main=s.find('main') or s.body or s
  for x in main.select('script,style,nav,footer'):x.decompose()
  body=main.get_text(' ',strip=True)
  row=dict(index=i,url=u,final=r.url,status=r.status_code,redirects=[{'url':x.url,'status':x.status_code} for x in r.history],seconds=elapsed,bytes=len(r.content),title=title,description=meta.get('description'),robots=meta.get('robots'),xrobots=r.headers.get('x-robots-tag'),canonical=canonical,h1=[h.get_text(' ',strip=True) for h in s.select('h1')],hreflang=[dict(hreflang=x.get('hreflang'),href=x.get('href')) for x in s.select('link[hreflang]')],schemas=ld,links=links,images=len(s.select('img')),missing_alt=len(s.select('img:not([alt])')),empty_alt=len(s.select('img[alt=""]')),text=body)
  return row
 except Exception as e:return {'url':u,'error':str(e)}
with ThreadPoolExecutor(max_workers=3) as ex:
 rows=list(ex.map(check,enumerate(dict.fromkeys(selected))))
(P/'product-crawl.json').write_text(json.dumps(rows,ensure_ascii=False,indent=2))
print('PAGES',len(rows),'STATUS',collections.Counter(r.get('status','error') for r in rows))
for r in rows:
 print(r.get('status'),r['url'],r.get('title'),r.get('h1'), 'canonical',r.get('canonical'),'text',len(r.get('text','')))
