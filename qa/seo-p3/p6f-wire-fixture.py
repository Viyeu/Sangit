import http.server, ssl, sys, time, gzip
from pathlib import Path

root = Path(sys.argv[1])
assert root.resolve() == root and root.parent == Path('/tmp') and root.name.startswith('seo-wire-')
class Fixture(http.server.BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'
    def log_message(self,*args):
        pass
    def do_POST(self):
        from datetime import datetime, timedelta
        from zoneinfo import ZoneInfo
        import json
        page='https://sangit.vn/daikin-ftkb25zvmv-1hp-chon-cong-suat-bao-duong.html'
        end=datetime.now(ZoneInfo('America/Los_Angeles')).date()-timedelta(days=3)
        expected={'startDate':str(end-timedelta(days=27)),'endDate':str(end),'dimensions':['query','page'],'type':'web','dataState':'final','aggregationType':'auto','rowLimit':1000,'startRow':0,'dimensionFilterGroups':[{'groupType':'and','filters':[{'dimension':'page','operator':'equals','expression':page}]}]}
        if self.headers.get('Authorization') != 'Bearer qa-wire-synthetic-only' or self.rfile.read(int(self.headers.get('Content-Length','0'))) != json.dumps(expected,separators=(',',':')).encode():
            self.send_error(400)
            return
        mode=self.path
        if mode=='/slow':
            time.sleep(4)
        row={'keys':['QA-PRIVATE-QUERY',page],'clicks':1,'impressions':10,'ctr':0.1,'position':4}
        body=json.dumps({'responseAggregationType':'byPage','rows':[row]},indent=2).encode()
        code=200
        extra={}
        if mode=='/redirect':
            code=302
            extra['Location']='https://localhost:18765/ok'
        elif mode=='/unauthorized':
            code=401
        elif mode=='/oversize':
            body=b'x'*1048577
        elif mode=='/gzip':
            body=gzip.compress(body)
            extra['Content-Encoding']='gzip'
        elif mode=='/foreign':
            row['keys'][1]='https://sangit.vn/other.html'
            body=json.dumps({'responseAggregationType':'byPage','rows':[row]}).encode()
        elif mode=='/duplicate':
            body=b'{"responseAggregationType":"byPage","rows":[],"rows":[]}'
        elif mode=='/empty':
            body=b'{"responseAggregationType":"byPage","rows":[]}'
        elif mode not in ('/ok','/truncated','/missing_length','/slow'):
            code=404
        try:
            self.send_response(code)
            self.send_header('Content-Type','application/json')
            if mode!='/missing_length':
                self.send_header('Content-Length',str(len(body)+(10 if mode=='/truncated' else 0)))
            self.send_header('Connection','close')
            for k,v in extra.items():
                self.send_header(k,v)
            self.end_headers()
            self.wfile.write(body)
        except (BrokenPipeError, ConnectionResetError, ssl.SSLError):
            pass
        self.close_connection=True
server=http.server.ThreadingHTTPServer(('127.0.0.1',18765),Fixture)
ctx=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
ctx.minimum_version=ssl.TLSVersion.TLSv1_2
ctx.load_cert_chain(root/'server.pem',root/'server.key')
server.socket=ctx.wrap_socket(server.socket,server_side=True)
(root/'ready').write_text('ready',encoding='ascii')
server.serve_forever()
