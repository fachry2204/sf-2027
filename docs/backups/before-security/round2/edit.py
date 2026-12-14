import io,re,os,shutil
def load(p): return io.open(p,encoding='utf-8',newline='').read()
def save(p,s): io.open(p,'w',encoding='utf-8',newline='').write(s)
def keep(p):
    d='docs/backups/before-security/round2/'+p.replace('/','__')
    if not os.path.exists(d): shutil.copy(p,d)
def edit(p,old,new,n=1):
    keep(p); s=load(p); nl='\r\n' if '\r\n' in s else '\n'; s=s.replace('\r\n','\n')
    assert s.count(old)==n,(p,old,s.count(old)); save(p,s.replace(old,new).replace('\n',nl))

keep('app/helpers.php'); s=load('app/helpers.php'); nl='\r\n' if '\r\n' in s else '\n'
helper='''
if(!function_exists('error_message')) {
    /**
     * The text a person may see for a failure. Messages this application wrote are kept;
     * database, PHP and library errors are logged and replaced with a general sentence.
     */
    function error_message(\\Throwable $e): string
    {
        $ours = in_array(get_class($e), [\\Exception::class, \\RuntimeException::class, \\InvalidArgumentException::class], true)
            || str_starts_with(get_class($e), 'App\\\\')
            || $e instanceof \\Illuminate\\Validation\\ValidationException
            || $e instanceof \\Illuminate\\Auth\\Access\\AuthorizationException
            || $e instanceof \\Symfony\\Component\\HttpKernel\\Exception\\HttpExceptionInterface;

        if ($ours && ! preg_match('~SQLSTATE|cURL error|\\.php\\b|/var/|[A-Z]:\\\\\\\\~', $e->getMessage())) {
            return $e->getMessage();
        }

        report($e);

        return __('Something went wrong. Please try again.');
    }
}
'''
save('app/helpers.php', s.rstrip()+nl+helper.replace('\n',nl))

pat=re.compile(r"(withErrors\(\s*(?:\[\s*'(?:error|cover)'\s*=>\s*)?|'(?:errors|message|error)'\s*=>\s*\[?|'cover'\s*=>\s*|abort\(\d+,\s*)\$(\w+)->getMessage\(\)")
total=0
for root,_,files in os.walk('app'):
    for f in files:
        p=os.path.join(root,f).replace('\\','/')
        if not p.startswith(('app/Http/','app/V2/')) or not p.endswith('.php'): continue
        s=load(p); n=0
        def sub(m):
            global total
            start=max(s.rfind(';\n',0,m.start()),s.rfind('{\n',0,m.start()),s.rfind(';\r\n',0,m.start()),s.rfind('{\r\n',0,m.start()))
            stmt=s[start:m.start()]
            line=s[s.rfind('\n',0,m.start()):m.start()]
            if 'Log::' in stmt or 'logger(' in stmt or line.strip().startswith('//'): return m.group(0)
            total+=1
            return m.group(1)+'error_message($'+m.group(2)+')'
        new=pat.sub(sub,s)
        if new!=s: keep(p); save(p,new)
print('replaced',total)

# A verified account may add a missing document but not swap an existing one.
edit('app/Http/Controllers/ProfileController.php', """            $profile    = $user->profile;

            // Store file""", """            $profile    = $user->profile;

            // Verified identity is locked; staff can still change it from User Management.
            if ($profile->status === 'verified' && $profile->identities()->where('type', $type)->exists()) {
                return redirect()->back()->withErrors(__('Your account is verified, so this document is locked. Contact the administrator to change it.'));
            }

            // Store file""")

keep('resources/lang/id.json'); s=load('resources/lang/id.json'); nl='\r\n' if '\r\n' in s else '\n'
add={"Something went wrong. Please try again.":"Terjadi kesalahan. Silakan coba lagi.",
     "Your account is verified, so this document is locked. Contact the administrator to change it.":"Akun Anda sudah terverifikasi, sehingga dokumen ini dikunci. Hubungi administrator untuk menggantinya.",
     "Locked":"Terkunci"}
body=s.rstrip()[:-1].rstrip()
for k,v in add.items():
    if '"%s":'%k not in s: body+=','+nl+'    "%s": "%s"'%(k,v)
save('resources/lang/id.json', body+nl+'}'+nl)
