import json
import os
import subprocess
import sys
import uuid
from pathlib import Path

issues = {
    'ready': 'WhatsApp gönderime hazır değil',
    'ai': 'otomatik yanıt kapalı',
    'model': 'OpenAI model erişimi doğrulanamadı',
    'workers': 'WhatsApp işçisi eksik',
    'queue': 'yanıt kuyruğu gecikti',
    'delivery': 'mesaj gönderimi başarısız',
    'catalog': 'ürün kataloğu sorgusu veya takip sorusu denetimi başarısız',
    'generation': 'yapay zekâ yanıt üretemedi',
}


def failures(report):
    return [key for key in issues if report.get(key) is not True]


def transition(previous, errors, key):
    if not errors:
        return {}
    if previous.get('errors') == errors:
        return previous
    return {'key': key, 'errors': errors}


def probe():
    try:
        result = subprocess.run(
            ['ssh', '-oBatchMode=yes', '-oConnectTimeout=8', 'vps-sportoonline',
             'export LC_ALL=C; cd /var/www/quikecommerce/backend-laravel && WA_ACTIVATE=no php'],
            input=Path(__file__).with_name('health.php').read_bytes(),
            capture_output=True, check=True, timeout=35)
        report = json.loads(result.stdout)
        if isinstance(report, dict):
            return failures(report)
    except (OSError, subprocess.SubprocessError, ValueError):
        return ['probe']
    return ['probe']


def main():
    errors = probe()
    print('WhatsApp', ', '.join(errors) or 'OK', flush=True)
    if sys.argv[1:] != ['--notify']:
        return int(bool(errors))
    state = Path(os.environ['STATE_DIRECTORY']) / 'incident.json'

    def save(data):
        tmp = state.with_suffix('.tmp')
        tmp.write_text(json.dumps(data))
        tmp.replace(state)

    previous = json.loads(state.read_text()) if state.exists() else {}
    incident = transition(previous, errors, str(uuid.uuid4()))
    if incident != previous:
        save(incident)
    if incident and 'task' not in incident:
        details = ', '.join(issues.get(code, 'sunucu kontrolü çalışmadı') for code in errors)
        request = dict(project='quickecommerce', key='whatsapp-health-' + incident['key'],
                       message=f'WhatsApp Business kontrolü. {details}. Canlı durumu yeniden doğrula ve sorunu incele. Müşteriye test mesajı gönderme.')
        task = subprocess.run([Path.home() / '.local/share/lola-local/bin/lola-gorev'],
                              input=json.dumps(request), text=True, stdout=subprocess.PIPE,
                              timeout=45, check=True).stdout.strip()
        if not task:
            raise RuntimeError('Lola görev kimliği alınamadı')
        save(dict(incident, task=task))
        print('Lola', task)
    return 0


if __name__ == '__main__':
    sys.exit(main())
