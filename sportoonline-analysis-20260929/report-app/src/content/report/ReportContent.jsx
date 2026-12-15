import React from 'react';
import { DataComponent, DataTable, ReportSection, RichNarrative, useDataApp } from '../../data-app-public.jsx';
import sections from './sections.json';
import documents from './documents.json';
import sourcePreviews from './source-previews.json';

const labels = {main:'Ana rapor',technical:'Teknik inceleme',competitors:'Rakipler',pdf:'PDF denetimi',measurement:'GA4 / GSC',claude:'Claude görüşü'};
const targets = Object.fromEntries(documents.map(doc => [doc.path.split('/').pop(),`#document-${doc.id}`]));
function safeLinks(markdown) {
  return markdown.replace(/\[([^\]]+)\]\(([^)]+)\)/g,(match,label,url) => {
    if (/^(https?:|#|mailto:)/.test(url)) return match;
    const target=targets[url.split('#')[0].split('/').pop()];
    return target ? `[${label}](${target})` : `${label} (yerel kaynak: ${url})`;
  });
}
function cell(value) {
  const text=safeLinks(String(value ?? ''));
  const parts=text.split(/(\[[^\]]+\]\([^)]+\))/g);
  return <div className="sportoonline-cell">{parts.map((part,i)=>{
    const m=part.match(/^\[([^\]]+)\]\(([^)]+)\)$/);
    return m ? <a key={i} href={m[2]}>{m[1]}</a> : <React.Fragment key={i}>{part}</React.Fragment>;
  })}</div>;
}
export function ReportContent() {
  const { snapshot, visible, appTitle, setAppTitle, canEdit, mode } = useDataApp();
  return <article className="report-content sportoonline-report" lang="tr" aria-label="Sportoonline derin analiz raporu">
    <header className="report-hero">
      <h1 data-data-app-title contentEditable={canEdit && mode === 'edit'} suppressContentEditableWarning
        onBlur={canEdit && mode === 'edit' ? event => setAppTitle(event.currentTarget.textContent.trim() || appTitle) : undefined}>{appTitle}</h1>
      <RichNarrative id="sportoonline:scope" value={documents[0].intro.split('\n').slice(1).join('\n')} />
    </header>
    <nav className="sportoonline-navigation" aria-label="Rapor ve ekler">
      {documents.map(doc=><a key={doc.id} href={`#document-${doc.id}`}>{labels[doc.id] || doc.id}</a>)}
    </nav>
    {documents.map(doc=><div className="sportoonline-document" id={`document-${doc.id}`} key={doc.id}>
      {doc.id !== 'main' && <RichNarrative id={`${doc.id}:introduction`} value={safeLinks(doc.intro.replace(/^# /,'## '))} sourcePreviews={sourcePreviews} />}
      <details className="sportoonline-contents"><summary>Bölümlere git — {labels[doc.id]}</summary>
        <ol>{sections.filter(sec=>sec.document===doc.id).map(sec=><li key={sec.id}><a href={`#section-${sec.id}`}>{sec.title}</a></li>)}</ol>
      </details>
      {sections.filter(sec=>sec.document===doc.id).map(section => visible(section.id) && <div id={`section-${section.id}`} key={section.id}>
        <ReportSection id={section.id} queryId={section.queryId} title={section.title} showHeading={false}
          sourceRows={snapshot.queries[section.queryId].rows}>
          {section.blocks.map(block => block.type === 'table' ? <DataComponent key={block.id} id={block.id} title={section.title + ' — tablo'} queryId={block.queryId} kind="table" sourceRows={snapshot.queries[block.queryId].rows}>
            <DataTable rows={snapshot.queries[block.queryId].rows} columns={block.columns.map(col=>({...col,renderCell:cell}))} searchable={false} caption={section.title} />
          </DataComponent> : <RichNarrative key={block.id} id={block.id} value={safeLinks(block.markdown)} sourcePreviews={sourcePreviews} label="Bölümü düzenle" />)}
        </ReportSection>
      </div>)}
    </div>)}
  </article>;
}
