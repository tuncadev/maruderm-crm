module.exports = {
  '/api/**': {
    target: `http://127.0.0.1:${process.env.CRM_BACKEND_PORT || '8011'}`,
    changeOrigin: true,
  },
};
