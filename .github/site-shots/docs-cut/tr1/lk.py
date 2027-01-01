import sys
from lib import *
for t in sys.argv[1].split('|'):
    print(t,'=>',look(t),end=' ; ')
print()
