import subprocess
P='../public/';D=1.06;C=[c/D for c in (0,2.45,5.05,8.35,15.5,18.4,22.4,26.75,30.25,35.05)];FIN=41.5/D+2.4
E=[('ding',C[3]+1.95,.35),('ding',C[5]+1.75,.35),('ding',C[6]+2.05,.35),('ding',C[7]+1.0,.35),('ding',C[8]+.75,.4),('whoosh',C[2]+1.15,.6),('whoosh',C[3]+3.9,.6),('whoosh',C[9]+.1,.6)]+[('whoosh',c-.05,.4) for c in (C[1],C[4],C[6])]+[('switch',C[4]+i*(C[5]-C[4])/7.4,.45) for i in range(1,7)]
i=['-i','voix/voix.flac','-i',P+'musique.wav'];f=[f"[1]atrim=0:{FIN},asetpts=N/SR/TB,aresample=48000,volume=.5,afade=t=in:d=0.4,afade=t=out:st={FIN-1.6:.2f}:d=1.6[mu]","[0]apad,atrim=0:%.2f,asplit[v1][v2]"%FIN,"[mu][v2]sidechaincompress=threshold=.03:ratio=5:attack=40:release=420[md]"]
for k,(n,t,v) in enumerate(E): i+=['-i',P+f'sfx/{n}.wav'];f.append(f"[{k+2}]aresample=48000,volume={v},adelay={int(t*1000)}:all=1[e{k}]")
f.append('[v1][md]'+''.join(f'[e{k}]' for k in range(len(E)))+f"amix=inputs={len(E)+2}:normalize=0:duration=first,aformat=channel_layouts=stereo,loudnorm=I=-14:TP=-1.2,aresample=48000[o]")
subprocess.run(['ffmpeg','-y','-loglevel','error',*i,'-filter_complex',';'.join(f),'-map','[o]','audio.wav'],check=True);print(FIN)
