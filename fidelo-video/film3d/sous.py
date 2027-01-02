import json
D=1.06; m=[x for x in json.load(open('voix/mots.json')) if x[2]!='-être']
T="Elle vient acheter un croissant. Demain, elle ira peut-être *ailleurs. Sauf si elle repart avec *votre *carte *de *fidélité. Elle scanne le *code au comptoir. Aucune *application à télécharger : sa carte est déjà dans *son *téléphone. À chaque *visite, un *point de plus. Elle repasse dans votre *rue ? Sa carte se *rappelle à_elle. Trois *semaines sans la voir ? Fidelo lui *écrit, tout *seul. Et le jour de son *anniversaire, un point *offert. Dix *points : c'est *vous qui *offrez. Et elle *revient, encore."
w=T.replace('à_elle','à_elle').replace(' :','\u00a0:').replace(' ?','\u00a0?').split(' ')
n=lambda s:s.replace("'",'')
r=[];i=0
while i<len(m):
    if m[i][2]=='c': r.append(m[i][0]);i+=2;continue
    r.append(m[i][0]);i+=1
ends={};L=[]
cut=[]
cur=[]
r2=[];q=0
for x in w: r2.append(r[q]);q+=2 if '_' in x else 1
r=r2
for j,x in enumerate(w):
    cur.append([round(r[j]/D,3),x.lstrip('*').replace('_','\u00a0'),int(x.startswith('*'))])
    if x[-1] in '.?:' or (x[-1]==',' and len(cur)>=2) or (x=='Demain,' and 0): cut.append(cur);cur=[]
for j,c in enumerate(cut):
    nx=cut[j+1][0][0] if j+1<len(cut) else 35.05/D
    L.append({'a':c[0][0],'b':round(nx-.05,3),'m':c})
print(len(w),len(r));[print(l['a'],l['b'],' '.join(q[1] for q in l['m'])) for l in L]
json.dump(L,open('sous.json','w'),ensure_ascii=False)
