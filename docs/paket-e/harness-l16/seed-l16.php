<?php // Data uji L-16. HANYA untuk database lokal; menolak jalan di luar APP_ENV=local.
chdir(dirname(__DIR__, 3)); require 'vendor/autoload.php'; $a=require 'bootstrap/app.php'; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! app()->environment('local') || ! getenv('SANDI_UJI')) { exit("Butuh APP_ENV=local dan SANDI_UJI.\n"); }
use App\Models\{User,Course,Lesson,Enrollment,LessonProgress,PostTest,PostTestQuestion,Certificate,Transaction};
foreach(User::all() as $u){$u->password=getenv('SANDI_UJI');$u->email_verified_at=now();$u->saveQuietly();}
$c=Course::with('modules.lessons')->find(1); $m=$c->modules->first();
// PDF
$pdf=new Spipu\Html2Pdf\Html2Pdf('P','A4','en'); $h='';for($i=1;$i<=6;$i++)$h.='<page><h1>Unit Kompetensi '.$i.'</h1><p>'.str_repeat('Menyusun rencana pelatihan berbasis kompetensi sesuai SKKNI. ',60).'</p></page>'; $pdf->writeHTML($h);
Storage::disk('local')->put('lesson_documents/uji.pdf',$pdf->output('','S'));
$n=$m->lessons->max('order');
foreach([['document','Materi PDF uji','lesson_documents/uji.pdf'],['task','Tugas praktik uji','<p>Unggah dokumen rencana pelatihan.</p>']] as $x) Lesson::firstOrCreate(['module_id'=>$m->id,'slug'=>Str::slug($x[1])],['title'=>$x[1],'type'=>$x[0],'content'=>$x[2],'order'=>++$n]);
Lesson::where('type','text')->first()?->update(['content'=>'<h2>Tabel kompetensi</h2><p>Paragraf pembuka materi pelatihan.</p><table><thead><tr><th>Kode Unit</th><th>Judul Unit Kompetensi</th><th>Elemen</th><th>Kriteria Unjuk Kerja</th><th>Durasi</th></tr></thead><tbody><tr><td>N.78SPS02.001.1</td><td>Merancang Program Pelatihan</td><td>Mengidentifikasi kebutuhan</td><td>Kebutuhan pelatihan dianalisis sesuai prosedur</td><td>120 menit</td></tr></tbody></table><p>https://contoh.trilogikaedutama.id/materi/pelatihan/berbasis/kompetensi/dokumen-panjang-sekali-tanpa-spasi</p><pre><code>$hasil = $peserta->map(fn ($p) =&gt; $p->nilai)->filter()->average(); // baris kode panjang</code></pre>']);
foreach([5,6] as $uid) foreach([1,2,3] as $cid) Enrollment::firstOrCreate(['user_id'=>$uid,'course_id'=>$cid],['status'=>'active','enrolled_at'=>now()]);
foreach(['pre_test'=>'Pre-Test','post_test'=>'Post-Test Uji Kompetensi'] as $t=>$ti){ $p=PostTest::withoutGlobalScopes()->firstOrCreate(['course_id'=>$t=='pre_test'?2:1,'type'=>$t],['title'=>$ti,'duration_minutes'=>30,'is_active'=>1,'passing_score'=>60]); 
 if(DB::table('post_test_questions')->where('post_test_id',$p->id)->count()==0) for($i=1;$i<=12;$i++){ $q=DB::table('post_test_questions')->insertGetId(array_intersect_key(['post_test_id'=>$p->id,'question_text'=>"Soal $i: Langkah pertama dalam menyusun rencana pelatihan berbasis kompetensi adalah melakukan analisis kebutuhan. Manakah pernyataan yang paling tepat?",'order'=>$i,'points'=>1,'created_at'=>now(),'updated_at'=>now()],array_flip(Schema::getColumnListing('post_test_questions')))); foreach(range(0,3) as $k) DB::table('post_test_options')->insert(array_intersect_key(['question_id'=>$q,'post_test_question_id'=>$q,'option_text'=>"Pilihan ".chr(65+$k)." dengan uraian jawaban yang cukup panjang untuk dua baris",'is_correct'=>$k==0,'order'=>$k,'created_at'=>now(),'updated_at'=>now()],array_flip(Schema::getColumnListing('post_test_options'))));}}
$all=Lesson::whereIn('module_id',$c->modules->pluck('id'))->pluck('id'); foreach($all as $l) LessonProgress::firstOrCreate(['user_id'=>5,'lesson_id'=>$l],['is_completed'=>1,'completed_at'=>now()]);
$c->update(['submission_enabled'=>1]);
$cert=Certificate::firstOrCreate(['user_id'=>5,'course_id'=>3],['certificate_code'=>'LMS-2026-00001','uuid'=>(string)Str::uuid(),'status'=>'published','final_score'=>88,'issued_at'=>now()]);
foreach([['pending','TRX-UJI1'],['paid','TRX-UJI2']] as $x) Transaction::firstOrCreate(['code'=>$x[1]],['user_id'=>5,'course_id'=>4,'amount'=>399000,'status'=>$x[0],'snap_token'=>'dummy']);
foreach(Course::all() as $k){ $w=App\Models\Lesson::whereHas('module',fn($q)=>$q->where('course_id',$k->id))->get(['slug','type']); if($k->id<3) echo $k->slug,' ',$w->map(fn($l)=>$l->type.':'.$l->slug)->implode(' | '),"\n"; }
echo 'CERT ',$cert->uuid,"\n";
