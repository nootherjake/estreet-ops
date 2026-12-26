"""Exercise actual v2 PHP admin and partner entry points with temporary fake v1 config.
No live services, real identities, credentials, Stripe or customer data are used.
Run: python3 tests/test_tasks.py (PHP 8.1+ with mbstring must be on PATH).
PHP_BIN may point to a compatible wrapper.
"""
import html
import http.client
import json
import os
import pathlib
import re
import shutil
import socket
import subprocess
import tempfile
import time
import unittest
import urllib.parse

ROOT = pathlib.Path(__file__).resolve().parents[1]
PHP = os.environ.get("PHP_BIN", "php")
A = "assistant-a@example.invalid"
B = "assistant-b@example.invalid"
P = "delivery@example.invalid"

class Tasks(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        root = pathlib.Path(self.tmp.name)
        work = root / "workorders"
        web = root / "public_html" / "hooks"
        data = root / "private-data"
        work.mkdir(); web.mkdir(parents=True); data.mkdir()
        self.data = data; self.work = work
        for f in ROOT.glob("workorders--*.php"):
            shutil.copy(f, work / f.name.removeprefix("workorders--"))
        for f in ROOT.glob("hooks--*.php"):
            shutil.copy(f, web / f.name.removeprefix("hooks--"))
        # lib.php and config2.php are server-only and absent from this repository.
        # Stub only the base helpers needed to load the real v2 entry points.
        (work / "lib.php").write_text("""<?php
const C_GREY='#64748B', C_BLUE='#2563EB', C_GREEN='#16A34A', C_AMBER='#D97706', C_RED='#DC2626';
function wo_data(string $path=''): string {return __DIR__.'/../private-data'.($path!==''?'/'.$path:'');}
function wo_cfg(): array {return ['partners'=>['delivery@example.invalid'=>'Delivery Fixture']];}
function wo_key(): string {return 'local-test-only-non-secret';}
function wo_sig(string $x,string $e): string {return hash_hmac('sha256',$x.'|'.$e,wo_key());}
function day_en($d): string {return $d;} function day_short($d): string {return $d;} function day_ja($d): string {return $d;}
function e($s): string {return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
""")
        (work / "config2.php").write_text("""<?php return ['portal_url'=>'/hooks/portal.php','admin_url'=>'/hooks/wo2.php','test_mode'=>true,'types'=>[],'businesses'=>[],'default_business'=>'estreet'];""")
        phash = subprocess.check_output([PHP, "-r", "echo password_hash('local-only-test',PASSWORD_DEFAULT);"], text=True)
        (data / "admin.json").write_text(json.dumps({"hash": phash}))
        with socket.socket() as s:
            s.bind(("127.0.0.1",0)); self.port=s.getsockname()[1]
        self.log = root / "server.log"
        with self.log.open("w") as log:
            self.server = subprocess.Popen([PHP, "-d", "session.save_path="+str(root), "-S", f"127.0.0.1:{self.port}", "-t", str(root/"public_html")], stdout=log, stderr=log)
        self.addCleanup(self.stop)
        for _ in range(100):
            try: self.request("/hooks/portal.php"); break
            except OSError: time.sleep(.05)
        else: self.fail("PHP server failed to start")

    def stop(self):
        self.server.terminate()
        try: self.server.wait(timeout=5)
        except subprocess.TimeoutExpired: self.server.kill()

    def request(self, path, form=None, cookies=None, origin=None):
        c = http.client.HTTPConnection("127.0.0.1",self.port,timeout=5)
        headers={}
        if cookies: headers["Cookie"]="; ".join(f"{k}={v}" for k,v in cookies.items())
        if form is not None: headers["Content-Type"]="application/x-www-form-urlencoded"
        if origin: headers["Origin"]=origin
        c.request("POST" if form is not None else "GET",path,urllib.parse.urlencode(form) if form is not None else None,headers)
        r=c.getresponse(); body=r.read().decode(); status=r.status; h=r.getheaders(); c.close()
        if status >= 500: self.fail(f"HTTP {status}: {body[:2000]}\n{self.log.read_text()[-4000:]}")
        if cookies is not None:
            for k,v in h:
                if k.lower()=="set-cookie":
                    key,val=v.split(";",1)[0].split("=",1)
                    if val: cookies[key]=urllib.parse.unquote(val)
                    else: cookies.pop(key,None)
        return status,body

    def db(self): return json.loads((self.data/"v2"/"internal-tasks.json").read_text())
    def csrf(self, body): return html.unescape(re.search(r'name="csrf" value="([^"]+)"',body).group(1))

    def test_end_to_end(self):
        admin={}; a={}; b={}; partner={}
        ap="/hooks/wo2.php?admin&tab=tasks"; pp="/hooks/portal.php?tab=tasks"
        self.assertNotIn("Assign a task",self.request(ap)[1])
        self.assertEqual(self.request(ap,{"pw":"local-only-test"},admin)[0],302)
        admin_body=self.request(ap,cookies=admin)[1]
        csrf=self.csrf(admin_body)
        def admin_post(**form):
            self.assertEqual(self.request(ap,dict(form,csrf=csrf),admin)[0],302)
            return self.request(ap,cookies=admin)[1]
        for email,name in [(A,"Assistant A"),(B,"Assistant B")]:
            self.assertIn("Task-only account created",admin_post(act="task_account_create",email=email,name=name))
        self.assertIn("already registered",admin_post(act="task_account_create",email=P,name="Collision"))
        self.assertIn("valid email",admin_post(act="task_account_create",email="invalid",name="Bad"))
        for email,title in [(A,"A_ONLY <script>alert(1)</script>"),(B,"B_ONLY"),(P,"PARTNER_ONLY")]:
            self.assertIn("Task assigned",admin_post(act="task_admin_save",title=title,details="Instructions",due="2027-01-05",priority="urgent",assignee=email))
        self.assertIn("valid deadline",admin_post(act="task_admin_save",title="Invalid",due="2027-02-30",priority="normal",assignee=A))
        self.assertEqual(len(self.db()["tasks"]),3)
        def login(email,cookies,kind="tk"):
            # Test-mode email goes to an isolated outbox, not a real mailbox.
            self.request("/hooks/portal.php",{"email":email},cookies)
            outbox=sorted((self.data/"v2"/"outbox").glob("*.html"))
            body=outbox[-1].read_text()
            link=html.unescape(re.search(r'href="([^"]*\?'+kind+r'=[a-f0-9]+)"',body).group(1))
            self.assertEqual(self.request(link,cookies=cookies)[0],302)
            if kind=="tk":
                self.assertNotEqual(self.request(link,cookies={})[0],302) # one-time token
            return self.request(pp,cookies=cookies)[1]
        pa=login(A,a); pb=login(B,b); pd=login(P,partner,"k")
        self.assertIn("A_ONLY &lt;script&gt;",pa); self.assertNotIn("B_ONLY",pa); self.assertNotIn("PARTNER_ONLY",pa)
        self.assertNotIn("B_ONLY",pd); self.assertIn("PARTNER_ONLY",pd)
        self.assertIn("Projects you can take",self.request("/hooks/portal.php?tab=jobs",cookies=partner)[1])
        self.assertIn("B_ONLY",pb); self.assertNotIn("A_ONLY",pb)
        # No access to regular delivery pages or POST actions from task-only sessions.
        for route in ["?tab=jobs","?tab=pay","?tab=profile","?tab=avail","?j=demo&e=delivery@example.invalid&t=bad","?apply"]:
            body=self.request("/hooks/portal.php"+route,cookies=a)[1]
            self.assertIn("My tasks",body); self.assertNotIn("Projects you can take",body); self.assertNotIn("PARTNER_ONLY",body)
        self.assertEqual(self.request(pp,{"act":"exp_claim","csrf":self.csrf(pa)},a)[0],403)
        tasks={t["assignee"]:t for t in self.db()["tasks"].values()}
        def update(cookies,body,email,status,result="Written outcome",csrf_override=None,origin=None):
            t=tasks[email]
            return self.request(pp,{"act":"task_update","csrf":csrf_override if csrf_override is not None else self.csrf(body),"id":t["id"],"rev":str(t["rev"]),"status":status,"result":result},cookies,origin)
        self.assertEqual(update(a,pa,B,"done")[0],200)
        self.assertEqual(self.db()["tasks"][tasks[B]["id"]]["status"],"todo")
        self.assertEqual(update(partner,pd,A,"done")[0],200)
        self.assertEqual(self.db()["tasks"][tasks[A]["id"]]["status"],"todo")
        self.assertEqual(update(a,pa,A,"done",csrf_override="wrong")[0],403)
        self.assertEqual(update(a,pa,A,"done",origin="https://wrong.example")[0],403)
        self.assertIn("Unable to save",update(a,pa,A,"done",result="")[1])
        self.assertIn("Saved.",update(a,pa,A,"done",result="<img src=x onerror=alert(1)>")[1])
        self.assertEqual(self.db()["tasks"][tasks[A]["id"]]["status"],"done")
        self.assertIn("&lt;img src=x",self.request(ap,cookies=admin)[1])
        self.assertIn("Unable to save",update(a,pa,A,"doing")[1])
        # Admin can reassign; former assignee loses visibility and result isn't disclosed.
        t=self.db()["tasks"][tasks[A]["id"]]
        admin_post(act="task_admin_save",id=t["id"],rev=str(t["rev"]),title="Reassigned",details="Other",due=t["due"],priority="normal",assignee=B)
        self.assertNotIn("Reassigned",self.request(pp,cookies=a)[1])
        self.assertIn("Reassigned",self.request(pp,cookies=b)[1])
        self.assertNotIn("onerror=alert",self.request(pp,cookies=b)[1])
        # Invalidated sessions must not access tasks.
        self.assertIn("sessions revoked",admin_post(act="task_account_toggle",email=B,active="0"))
        self.assertEqual(self.request(pp,cookies=b)[0],302)
        self.assertNotIn("B_ONLY",self.request(pp,cookies=b)[1])
        # Task operations did not create delivery partner records, job files or payout records.
        v2=self.data/"v2"
        self.assertFalse((v2/"partners.json").exists())
        self.assertEqual(list((v2/"jobs").glob("*.json")),[])
        self.assertTrue((v2/"internal-tasks.json").exists())
        self.assertEqual((v2/"internal-tasks.json").stat().st_mode & 0o777,0o600)
        # Reject bad admin CSRF without saving.
        count=len(self.db()["tasks"])
        self.request(ap,{"act":"task_admin_save","csrf":"wrong","title":"Unauthorized","due":"2027-01-05","priority":"normal","assignee":A},admin)
        self.assertEqual(len(self.db()["tasks"]),count)

    def test_line_support(self):
        admin={}; operator={}; other={}; partner={}
        ap="/hooks/wo2.php?admin&tab=support"; public="/hooks/support.php"; pt="/hooks/portal.php?tab=tasks"
        link="https://lin.ee/fictitious-test-only"
        self.assertNotIn("LINE Call setup", self.request(ap)[1])
        self.assertNotIn(link, self.request(public)[1])
        self.assertIn("Messages only", self.request(public)[1])
        self.assertIn("Message on LINE", self.request(public)[1])
        self.assertEqual(self.request(public, {"hours":"2"})[0],405)
        self.request(ap,{"pw":"local-only-test"},admin)
        csrf=self.csrf(self.request(ap,cookies=admin)[1])
        def post(path=ap, **fields):
            self.assertEqual(self.request(path,dict(fields,csrf=csrf),admin)[0],302)
            return self.request(path,cookies=admin)[1]
        for email,name in [(A,"Operator"),(B,"Other assistant")]:
            self.assertIn("created", post("/hooks/wo2.php?admin&tab=tasks",act="task_account_create",email=email,name=name))
        post("/hooks/wo2.php?admin&tab=tasks",act="task_admin_save",title="Fixture task",details="Test",due="2027-01-05",priority="normal",assignee=B)
        opts=dict(act="support_save",line_call_url=link,hours="2",confirmed="1",operator=A)
        self.request(ap,dict(opts,csrf="bad"),admin)
        self.assertFalse((self.data/"v2"/"support-settings.json").exists())
        self.assertIn("confirm",post(**dict(opts,confirmed="0")))
        self.assertIn("confirm",post(**dict(opts,line_call_url="https://line.me.evil.invalid/foo")))
        self.assertIn("confirm",post(**dict(opts,line_call_url="https://line.me@evil.invalid/foo")))
        self.assertIn("active task-only",post(**dict(opts,operator=P)))
        self.assertIn("saved",post(**dict(opts,hours="0")))
        self.assertNotIn(link,self.request(public)[1])
        def login(email,cookies,kind):
            self.request("/hooks/portal.php",{"email":email},cookies)
            email_body=sorted((self.data/"v2"/"outbox").glob("*.html"))[-1].read_text()
            u=html.unescape(re.search(r'href="([^"]*\?'+kind+r'=[a-f0-9]+)"',email_body).group(1))
            self.assertEqual(self.request(u,cookies=cookies)[0],302)
            return self.request(pt,cookies=cookies)[1]
        op=login(A,operator,"tk"); oth=login(B,other,"tk"); deliv=login(P,partner,"k")
        self.assertIn("Support duty",op); self.assertNotIn("Support duty",oth); self.assertNotIn("Support duty",deliv)
        self.assertEqual(self.request(pt,{"act":"support_duty","csrf":self.csrf(oth),"hours":"2"},other)[0],403)
        self.assertEqual(self.request(pt,{"act":"support_duty","csrf":"bad","hours":"2"},operator)[0],403)
        self.assertIn("Support duty updated",self.request(pt,{"act":"support_duty","csrf":self.csrf(op),"hours":"2"},operator)[1])
        page=self.request(public+"?ref=PRIVATE_SECRET")[1]
        self.assertIn(link,page); self.assertIn("On duty",page)
        self.assertNotIn("PRIVATE_SECRET",page); self.assertNotIn(A,page); self.assertNotIn(B,page)
        support=self.request("/hooks/portal.php?tab=support",cookies=partner)[1]
        self.assertIn(link,support); self.assertIn("Support",support)
        nav = re.search(r'<nav class="tabbar partner-tabs[^>]*translate="no"[^>]*>(.*?)</nav>', support, re.S).group(1)
        self.assertEqual(len(re.findall(r'<a\s', nav)), 6)
        self.assertEqual(nav.count('aria-current="page"'), 1)
        for route, label in [('jobs','Projects'),('tasks','Tasks'),('avail','Slots'),('pay','Payouts'),('profile','Profile'),('support','Support')]:
            self.assertIn('?tab=' + route, nav)
            self.assertIn('lang="en">' + label + '</span>', nav)
        self.assertEqual(nav.count('lang="ja"'), 6)
        self.assertNotIn('登録情報', nav)

        self.assertNotIn(link,self.request("/hooks/portal.php?tab=support",cookies={})[1])
        self.assertNotIn("Support duty",self.request("/hooks/portal.php?tab=support",cookies=other)[1])
        # Customer mail and signed report use a stable support page, not operator identity or credentials.
        lib=str(self.work/"lib2.php")
        result=subprocess.check_output([PHP,"-r",f'require {json.dumps(lib)}; $j=j2_blank(); $j["code"]="ES-FIXTURE"; $j["business"]="estreet"; $j["status"]="approved"; $j["cust_email"]="client@example.invalid"; j2_save($j); echo c2_send($j["code"],"booked"); echo c2_sig($j["code"]);'],text=True)
        self.assertRegex(result,r'^[a-f0-9]{64}$')
        mail=sorted((self.data/"v2"/"outbox").glob("*.html"))[-1].read_text()
        self.assertIn("https://estreet.jp/hooks/support.php",mail); self.assertNotIn(link,mail)
        report=self.request("/hooks/report.php?c=ES-FIXTURE&t="+result)[1]
        self.assertIn("https://estreet.jp/hooks/support.php",report)
        self.assertNotIn("https://estreet.jp/hooks/support.php",self.request("/hooks/report.php?c=ES-FIXTURE&t=bad")[1])
        state=self.data/"v2"/"support-settings.json"
        d=json.loads(state.read_text()); d["available_until"]=int(time.time())-1; state.write_text(json.dumps(d))
        self.assertNotIn(link,self.request(public)[1])
        self.assertEqual(state.stat().st_mode & 0o777,0o600)
        # Revoking operator access must stop live status even before the expiry.
        post(**opts)
        self.assertIn(link,self.request(public)[1])
        post("/hooks/wo2.php?admin&tab=tasks",act="task_account_toggle",email=A,active="0")
        self.assertNotIn(link,self.request(public)[1])

if __name__ == "__main__":
    unittest.main(verbosity=2)
