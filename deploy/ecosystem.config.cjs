// PM2 processes for the msgsaas app (run as Linux user msgsaas).
// Start/update:  pm2 startOrReload deploy/ecosystem.config.cjs && pm2 save
const path = require('path');
const APP = path.resolve(__dirname, '..');
const PHP = process.env.MSGSAAS_PHP || 'php';

module.exports = {
  apps: [
    {
      name: 'msgsaas-horizon',
      cwd: APP,
      script: 'artisan',
      args: 'horizon',
      interpreter: PHP,
      autorestart: true,
      kill_timeout: 60000, // let running jobs finish on stop
      max_memory_restart: '512M',
      out_file: path.join(APP, 'storage/logs/horizon.out.log'),
      error_file: path.join(APP, 'storage/logs/horizon.err.log'),
      time: true,
    },
    {
      name: 'msgsaas-reverb',
      cwd: APP,
      script: 'artisan',
      args: 'reverb:start',
      interpreter: PHP,
      autorestart: true,
      max_memory_restart: '512M',
      out_file: path.join(APP, 'storage/logs/reverb.out.log'),
      error_file: path.join(APP, 'storage/logs/reverb.err.log'),
      time: true,
    },
  ],
};
