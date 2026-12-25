<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/backup_lib.php';try{echo backupRun().PHP_EOL;}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
