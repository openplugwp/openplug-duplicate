import { Browser, check, finish, form, php, settingsPages, uninstall, url, wp } from './lib.mjs';
const PAGE = '/wp-admin/admin.php?page=openplug-duplicate';
const admin = new Browser();
await admin.login();
await settingsPages(admin, PAGE, 'openplug_duplicate');

const r = php(`
  $cat=wp_insert_term('Wines','category')['term_id'];
  $content='<!-- wp:paragraph {"x":"a\\u003cb\\\\\\\\c"} --><p>C:\\\\dir "q" &amp;</p><!-- /wp:paragraph -->';
  $id=wp_insert_post(wp_slash(['post_title'=>'Orig \\\\ "x"','post_content'=>$content,'post_excerpt'=>'ex','post_status'=>'publish','post_category'=>[$cat],'tags_input'=>['a','b'],'menu_order'=>3]));
  update_post_meta($id,'arr',wp_slash(['k'=>'a\\\\b "c"','n'=>[1,2]]));add_post_meta($id,'multi','1');add_post_meta($id,'multi','2');add_post_meta($id,'_edit_lock','1:1');
  $n=\\OpenPlug\\Duplicate\\duplicate(get_post($id));if(is_wp_error($n))return $n;
  $a=get_post($id);$b=get_post($n);$terms=function($i){$t=wp_get_object_terms($i,['category','post_tag'],['fields'=>'ids']);sort($t);return $t;};
  $meta=function($i){$m=array_filter(get_post_meta($i),function($k){return strpos($k,'_openplug_duplicate_')!==0;},ARRAY_FILTER_USE_KEY);unset($m['_edit_lock'],$m['_edit_last'],$m['_pingme'],$m['_encloseme']);ksort($m);return $m;};
  return ['id'=>$id,'new'=>$n,'status'=>$b->post_status,'title'=>$b->post_title,'content'=>$a->post_content===$b->post_content&&$b->post_content===$content,'fields'=>$b->post_excerpt==='ex'&&$b->menu_order==3,'terms'=>$terms($id)===$terms($n)&&count($terms($n))===3,'meta'=>$meta($id)===$meta($n)&&count($meta($n))===2];`);
check('pings are not copied', php(`return get_post_meta(${r.new},'_pingme',true);`) === '');
check('draft', r.status === 'draft');
check('title', r.title === 'Orig \\ "x" (copy)', r.title);
for (const k of ['content', 'fields', 'terms', 'meta']) check(k, r[k] === true);

php(`update_option('openplug_duplicate',array('after'=>'edit','ask'=>0));return 1;`);
const list = await admin.open('/wp-admin/edit.php');
const link = list.text.match(new RegExp(`href="([^"]*openplug_duplicate[^"]*post=${r.id}\\b[^"]*)"`))?.[1];
check('row link', Boolean(link));
const click = await admin.open(link);
check('click opens the copy', click.status === 302 && /post\.php\?post=\d+&action=edit/.test(click.to), click.to);
check('editor script loads', (await admin.follow(click)).text.includes('openplug-duplicate/assets/editor.js'));
check('needs a nonce', (await admin.open(link.replace(/_wpnonce=\w+/, '_wpnonce=bad'))).status === 403);
check('needs a login', (await new Browser().open(link)).status !== 200);

wp('user', 'create', 'writer', 'writer@example.test', '--role=author', '--user_pass=writer');
const others = php(`wp_set_current_user(username_exists('writer'));return \\OpenPlug\\Duplicate\\can_duplicate(get_post(${r.id}));`);
check('authors cannot copy the posts of others', others === false);

const parts = await admin.save(`${PAGE}&tab=settings`, 'openplug_duplicate', { suffix: ' bis', status: 'pending' });
check('settings saved', /Settings saved|<strong>Saved\./.test(parts.text));
const two = php(`$b=get_post(\\OpenPlug\\Duplicate\\duplicate(get_post(${r.id})));return [$b->post_title,$b->post_status];`);
check('settings used', two[0].endsWith('bis') && two[1] === 'pending', two);

// Saves settings from code. What is not named goes back to its default.
const set = (values) => php(`update_option('openplug_duplicate',json_decode('${JSON.stringify(values)}',true));return 1;`);
const NS = '\\OpenPlug\\Duplicate\\';

// The settings never give more than the role allows.
set({ status: 'private', author: 'original', after: 'edit' });
wp('user', 'create', 'helper', 'helper@example.test', '--role=contributor', '--user_pass=helper');
const own = php(`return wp_insert_post(['post_title'=>'Mine','post_status'=>'draft','post_author'=>username_exists('helper')]);`);
const helper = new Browser();
await helper.login('helper', 'helper');
const helperLink = (await helper.open('/wp-admin/edit.php')).text.match(new RegExp(`href="([^"]*openplug_duplicate[^"]*post=${own}\\b[^"]*)"`))?.[1];
const helperClick = await helper.open(helperLink);
check('who can not publish opens the copy', /post\.php\?post=\d+/.test(helperClick.to), helperClick.to);
const last = php(`$p=get_posts(['post_status'=>'any','numberposts'=>1,'orderby'=>'ID'])[0];return [$p->post_title,$p->post_status,$p->post_author==username_exists('helper')];`);
check('who can not publish gets a draft, not a private post', last[0] === 'Mine (copy)' && last[1] === 'draft' && last[2], last);
const stolen = await helper.open(helperLink.replace(/post=\d+/, `post=${r.id}`));
check('the link of a post does not work for another', stolen.status === 403, stolen.status);
const roles = php(`
  $w=username_exists('writer');$h=username_exists('helper');$p=wp_insert_post(['post_title'=>'Of the writer','post_status'=>'publish','post_author'=>$w]);
  $admin=get_post(${NS}duplicate(get_post($p)));
  $by=wp_insert_post(['post_title'=>'Of the admin','post_status'=>'draft','post_author'=>1]);
  wp_set_current_user($w);$writer=get_post(${NS}duplicate(get_post($by)));
  wp_set_current_user(0);$code=get_post(${NS}duplicate(get_post($p)));
  return [$admin->post_status,$admin->post_author==$w,$writer->post_author==$w,$code->post_status,$code->post_author==$w];`);
check('an administrator can make private copies', roles[0] === 'private');
check('author of the original kept', roles[1]);
check('an author can not sign as someone else', roles[2]);
check('from code the settings are followed', roles[3] === 'private' && roles[4], roles);

// Terms, custom fields, and what other plugins see.
set({});
const deep = php(`global $wpdb;
  register_taxonomy('post_translations','post');register_taxonomy('reserved','post',['capabilities'=>['assign_terms'=>'manage_options']]);register_taxonomy('open_tax','post');register_taxonomy('language','post',['public'=>false,'capabilities'=>['assign_terms'=>'manage_options']]);
  $w=username_exists('writer');$p=wp_insert_post(['post_title'=>'Deep','post_status'=>'publish','post_author'=>$w]);
  foreach(['post_translations','reserved','open_tax','language'] as $t)wp_set_object_terms($p,'x',$t);
  $raw="\\xff\\xfe\\x00bin";$wpdb->query("ALTER TABLE $wpdb->postmeta MODIFY meta_value LONGBLOB");
  $wpdb->query("INSERT INTO $wpdb->postmeta (post_id,meta_key,meta_value) VALUES ($p,'raw',0xfffe0062696e),($p,'Case','A'),($p,'case','b'),($p,'_elementor_css','file'),($p,'_elementor_data','[]'),($p,'_wp_page_template','wide.php')");
  for($i=0;$i<1200;$i++)$many[]="($p,'many','$i')";$wpdb->query("INSERT INTO $wpdb->postmeta (post_id,meta_key,meta_value) VALUES ".implode(',',$many));
  set_post_thumbnail($p,wp_insert_attachment(['post_title'=>'Pic','post_mime_type'=>'image/png','post_status'=>'inherit'],'pic.png'));update_post_meta($p,'_thumbnail_id',999);
  $seen=null;add_action('wp_after_insert_post',function($id)use(&$seen){$seen=[get_post_meta($id,'Case',true),count(wp_get_object_terms($id,'open_tax'))];});
  add_action('save_post',function($id){add_post_meta($id,'case','default');});
  wp_set_current_user($w);$n=${NS}duplicate(get_post($p));
  $has=function($t)use($n){return count(wp_get_object_terms($n,$t));};
  $out=['raw'=>$wpdb->get_var("SELECT HEX(meta_value) FROM $wpdb->postmeta WHERE post_id=$n AND meta_key='raw'"),
    'case'=>$wpdb->get_col("SELECT meta_value FROM $wpdb->postmeta WHERE post_id=$n AND meta_key='case' ORDER BY meta_id"),
    'many'=>array_map('intval',get_post_meta($n,'many'))===range(0,1199),'thumb'=>get_post_meta($n,'_thumbnail_id'),'template'=>get_post_meta($n,'_wp_page_template',true),
    'terms'=>[$has('post_translations'),$has('reserved'),$has('open_tax'),$has('language')],'seen'=>$seen,'made'=>[metadata_exists('post',$n,'_elementor_css'),metadata_exists('post',$n,'_elementor_data')]];
  $wpdb->query("ALTER TABLE $wpdb->postmeta MODIFY meta_value LONGTEXT CHARACTER SET binary");
  $wpdb->query("DELETE FROM $wpdb->postmeta WHERE meta_key='raw'");$wpdb->query("ALTER TABLE $wpdb->postmeta MODIFY meta_value LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci");
  return $out;`);
check('custom fields byte by byte', deep.raw === 'FFFE0062696E', deep.raw);
check('names that differ only by case', deep.case.join() === 'A,b', deep.case);
check('more than a thousand rows, in order', deep.many);
check('featured image and template', deep.thumb.join() === '999' && deep.template === 'wide.php', deep);
check('a copy does not join the translations of the original', deep.terms[0] === 0);
check('only the terms the user may assign', deep.terms[1] === 0 && deep.terms[2] === 1, deep.terms);
check('the language stays, whoever makes the copy', deep.terms[3] === 1, deep.terms);
check('styles made for the original are not copied, their source is', deep.made.join() === 'false,true', deep.made);
check('other plugins are told when the copy is complete', deep.seen?.[0] === 'A' && deep.seen?.[1] === 1, deep.seen);

const broken = php(`global $wpdb;$count=function(){global $wpdb;return $wpdb->get_var("SELECT COUNT(*) FROM $wpdb->posts");};$before=$count();$wpdb->suppress_errors();
  add_filter('query',function($q){return strpos($q,'INSERT INTO')===0&&strpos($q,'SELECT')?'INSERT INTO nowhere VALUES (1)':$q;});
  $e=${NS}duplicate(get_post(${r.id}));return [is_wp_error($e),$before===$count()];`);
check('a copy that fails says so and leaves nothing', broken[0] && broken[1], broken);

set({ copy: ['excerpt'], skip_meta: ['mul*'] });
const little = php(`$b=get_post(${NS}duplicate(get_post(${r.id})));return [$b->post_excerpt,$b->menu_order,count(wp_get_object_terms($b->ID,'post_tag')),get_post_meta($b->ID,'arr')];`);
check('what is turned off is not copied', little[0] === 'ex' && little[1] === 0 && little[2] === 0 && little[3].length === 0, little);
set({ skip_meta: ['mul*'] });
check('custom fields left out by name', php(`$n=${NS}duplicate(get_post(${r.id}));return [count(get_post_meta($n,'multi')),count(get_post_meta($n,'arr'))];`).join() === '0,1');

// Lists: back where one was, and a message that tells the truth.
set({ after: 'list', status: 'private' });
const from = `${url}/wp-admin/edit.php?post_type=post&orderby=title&order=asc`;
const back = await admin.open(link, { headers: { referer: from } });
check('back to the same list', back.to.startsWith(from) && back.to.includes('openplug_made='), back.to);
const told = (await admin.follow(back)).text;
check('the message does not call a private copy a draft', / is ready\./.test(told) && !/It is a draft/.test(told));
check('no message outside the lists', !(await admin.open('/wp-admin/index.php?openplug_duplicated=5')).text.includes('items duplicated'));
const away = await admin.open(link, { headers: { referer: 'https://example.com/wp-admin/edit.php' } });
check('never to another site', away.to.startsWith(`${url}/wp-admin/`), away.to);

// Sends the form as a browser does, with the action written in the menu.
const bulk = async (browser, ids) => {
  const { text } = await browser.open('/wp-admin/edit.php');
  const nonce = form(text, 'name="post[]"').find(([k]) => k === '_wpnonce')[1];
  const action = text.match(/<option value="(openplug_duplicate\w*)"/)[1];
  const query = new URLSearchParams([['action', action], ['_wpnonce', nonce], ...ids.map((id) => ['post[]', id])]);
  return (await browser.follow(await browser.open(`/wp-admin/edit.php?${query}`, { headers: { referer: `${url}/wp-admin/edit.php` } }))).text;
};
set({});
const both = await bulk(admin, [r.id, own]);
check('several at once', both.includes('2 copies are ready.'), both.match(/<div[^>]*(?:notice|error|message)[\s\S]{0,300}/)?.[0] ?? both.slice(0, 300));
const mixed = await bulk(helper, [r.id, own]);
check('several at once, only the allowed ones', / is ready\./.test(mixed) && mixed.includes('1 item was not duplicated'), mixed.match(/<div class="notice[\s\S]{0,300}/)?.[0]);

php(`return (bool)wp_trash_post(${own});`);
const trash = (await admin.open('/wp-admin/edit.php?post_status=trash&post_type=post')).text;
check('not offered in the trash', trash.includes(`id="post-${own}"`) && !/href="[^"]*action=openplug_duplicate/.test(trash));
check('offered to view and edit', (await admin.open(`/?p=${r.id}`).then((x) => admin.follow(x))).text.includes('wp-admin-bar-openplug-duplicate'));
check('offered in a new post after its first save', (await admin.open('/wp-admin/post-new.php')).text.includes('window.openplugDuplicate'));
check('visitors never see it', !(await new Browser().open('/')).text.includes('openplug-duplicate'));

set({ exclude_types: ['page'] });
const types = php(`foreach(['acf-field-group','book'] as $t)register_post_type($t,['show_ui'=>true]);$s=${NS}supported_post_types();return array_map(function($t)use($s){return in_array($t,$s,true);},['post','page','book','acf-field-group','attachment','wp_template']);`);
check('content types', types.join() === 'true,false,true,false,false,false', types);

set({});
await (await import('./rework.mjs')).default(admin);
const left = uninstall('openplug-duplicate');
check('nothing left', left.length === 0, left);
finish('duplicate');
