"""Run against a fresh local mock only."""
import http.client, re, json, urllib.parse, time
cookie = ''
def send(**fields):
    global cookie
    client = http.client.HTTPConnection('127.0.0.1',18087)
    client.request('POST' if fields else 'GET','/',urllib.parse.urlencode(fields),
                   {'Content-Type':'application/x-www-form-urlencoded','Cookie':cookie})
    response = client.getresponse()
    cookie = response.getheader('Set-Cookie',cookie).split(';')[0]
    body = response.read().decode()
    assert response.status == (403 if fields.get('nonce')=='bad' else 200)
    assert 'Fatal error' not in body and '<b>Warning' not in body
    return body
def token():
    return re.search('name="nonce" value="(.*?)"',send())[1]
n=token()
send(nonce='bad',action='start')
first=send(nonce=n,action='start',profile='before')
base=re.search('Run ([a-f0-9]{24})',first)[1]
assert 'Wait ten' in send(nonce=n,action='start',profile='quick')
cookie=''
n=token()
assert base in send()
time.sleep(11)
second=send(nonce=n,action='start',profile='after',scenario='Failed upgrade',base=base)
run=re.search('Run ([a-f0-9]{24})',second)[1]
assert run!=base
assert send(nonce=n,history=run,action='filter',filter='Regression').count('<article>')==3
for fmt in ['html','json','csv']:
    body=send(nonce=n,history=run,action=fmt)
    assert run in body and base in body and 'Regression' in body
    if fmt=='json': assert len(json.loads(body)['results'])==32
print('HTTP checks passed')
